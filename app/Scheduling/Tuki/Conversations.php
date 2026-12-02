<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Conversations
{
    private const CHATS = 'scheduling.tuki_chats';

    private const MESSAGES = 'scheduling.tuki_messages';

    private function scope(string $owner, string $term)
    {
        return DB::table(self::CHATS)->where(['owner_id' => $owner, 'term_id' => $term]);
    }

    public function create(string $owner, string $term, string $id): array
    {
        app(AcademicHorizon::class)->find($term);
        DB::table(self::CHATS)->insertOrIgnore(['id' => $id, 'owner_id' => $owner, 'term_id' => $term, 'title' => 'New chat', 'updated_at' => now()]);

        return $this->detail($owner, $term, $id);
    }

    public function listing(string $owner, string $term, int $page): array
    {
        app(AcademicHorizon::class)->find($term);
        $rows = $this->scope($owner, $term)->orderByDesc('updated_at')->orderBy('id')
            ->offset(($page - 1) * 30)->limit(31)->get(['id', 'title', 'updated_at']);

        return ['chats' => $rows->take(30)->values(), 'hasMore' => $rows->count() > 30];
    }

    public function detail(string $owner, string $term, string $id, ?int $before = null): array
    {
        $chat = $this->scope($owner, $term)->where('id', $id)->first(['id', 'title', 'term_id']) ?? abort(404);
        $query = DB::table(self::MESSAGES)->where('chat_id', $id);
        if ($before !== null) {
            $query->where('ordinal', '<', $before);
        }
        $rows = $query->orderByDesc('ordinal')->limit(61)->get();

        $messages = $rows->take(60)->reverse()->values()->map($this->message(...));
        $ids = $messages->flatMap(fn (array $message) => array_column($message['attachments'] ?? [], 'id'))->unique()->all();
        if ($ids) {
            $available = app(Attachments::class)->available($owner, $term, $id, $ids);
            $messages = $messages->map(function (array $message) use ($available) {
                if (isset($message['attachments'])) {
                    $message['attachments'] = array_map(fn ($file) => $file + ['available' => isset($available[$file['id']])], $message['attachments']);
                }

                return $message;
            });
        }

        return ['chat' => $chat, 'messages' => $messages,
            'hasEarlier' => $rows->count() > 60, 'attachments' => app(Attachments::class)->staged($owner, $term, $id)];
    }

    private function message(object $row): array
    {
        $metadata = json_decode($row->metadata, true, flags: JSON_THROW_ON_ERROR);

        return ['ordinal' => (int) $row->ordinal, 'requestId' => $row->request_id, 'role' => $row->role,
            'content' => $row->content, 'metadata' => $metadata]
            + (isset($metadata['attachments']) ? ['attachments' => $metadata['attachments']] : []);
    }

    public function assistantMetadata(string $owner, string $term, string $chat, string $request): array
    {
        $this->scope($owner, $term)->where('id', $chat)->first() ?? abort(404);
        $row = DB::table(self::MESSAGES)->where(['chat_id' => $chat, 'request_id' => $request, 'role' => 'assistant'])->first() ?? abort(404);

        return $this->message($row)['metadata'];
    }

    public function memory(string $owner, string $term, string $id, int $ordinal, string $view): array
    {
        $this->scope($owner, $term)->where('id', $id)->first() ?? abort(404);
        $prior = DB::table(self::MESSAGES)->where('chat_id', $id)->where('ordinal', '<', $ordinal)
            ->where('metadata->view', $view)->orderByDesc('ordinal');
        $resolved = (clone $prior)->where('role', 'assistant')->whereNotNull('metadata->selection')->first();
        $choice = $resolved ? $this->message($resolved) : null;
        if ($choice) {
            $choice['ordinal'] = $choice['metadata']['choiceTurn'] ?? ($choice['ordinal'] - 1);
        }
        $recent = $prior->where('role', 'user')->whereNull('metadata->attachmentIds')
            ->limit(4)->get(['ordinal', 'content'])->reverse()->values();

        $preference = DB::table(self::MESSAGES)->where('chat_id', $id)->where('ordinal', '<', $ordinal)
            ->where('role', 'assistant')->whereNotNull('metadata->languagePreference')->orderByDesc('ordinal')->first();
        $messages = DB::table(self::MESSAGES)->where('chat_id', $id);
        $current = (clone $messages)->where('ordinal', $ordinal)->first() ?? abort(404);
        $previous = (clone $messages)->where('ordinal', $ordinal - 1)->where('role', 'assistant')->first();

        return ['recent' => $recent, 'choice' => $choice, 'previous' => $previous ? $this->message($previous) : null,
            'replyTo' => $this->message($current)['metadata']['replyTo'] ?? null, 'sentAt' => $current->created_at,
            'languagePreference' => $preference ? $this->message($preference)['metadata']['languagePreference'] : null];
    }

    // Reserve a pair of ordinals before making a provider call. Retries share the same pair.
    public function begin(string $owner, string $term, string $id, string $request, string $text, array $context, ?callable $validate = null, ?array $admission = null): array
    {
        return DB::transaction(function () use ($owner, $term, $id, $request, $text, $context, $validate, $admission) {
            $chat = $this->scope($owner, $term)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $messages = DB::table(self::MESSAGES)->where('chat_id', $id);
            $pair = (clone $messages)->where('request_id', $request)->get()->keyBy('role');
            if ($user = $pair->get('user')) {
                $savedContext = $this->message($user)['metadata'];
                $admission = $savedContext['placementAdmission'] ?? null;
                unset($savedContext['placementAdmission'], $savedContext['attachments']);
                abort_if($user->content !== $text || $savedContext != $context, 409, 'Use a new request for a different message.');

                if (! $pair->has('assistant') && $validate) {
                    $validate();
                }

                return ['ordinal' => (int) $user->ordinal, 'reply' => $pair->has('assistant') ? $this->message($pair['assistant']) : null, 'admission' => $admission];
            }

            if ($validate) {
                $validate();
            }
            if ($admission !== null) {
                $context['placementAdmission'] = $admission;
            }
            $last = (clone $messages)->where('role', 'user')->max('ordinal');
            $ordinal = $last === null ? 1 : (int) $last + 2;
            DB::table(self::MESSAGES)->insert(['chat_id' => $id, 'request_id' => $request, 'ordinal' => $ordinal,
                'role' => 'user', 'content' => $text, 'metadata' => json_encode((object) $context, JSON_THROW_ON_ERROR), 'created_at' => now()->toIso8601String()]);
            $this->scope($owner, $term)->where('id', $id)->update(['title' => $ordinal === 1
                ? ($text === '' ? 'File review' : Str::limit($text, 60)) : $chat->title, 'updated_at' => now()]);

            return ['ordinal' => $ordinal, 'reply' => null, 'admission' => $admission];
        });
    }

    public function finish(string $owner, string $term, string $id, string $request, string $text, array $metadata): array
    {
        return DB::transaction(function () use ($owner, $term, $id, $request, $text, $metadata) {
            $this->scope($owner, $term)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $pair = DB::table(self::MESSAGES)->where(['chat_id' => $id, 'request_id' => $request]);
            $user = (clone $pair)->where('role', 'user')->first() ?? abort(404);
            $context = $this->message($user)['metadata'];
            if (! empty($context['attachmentIds']) && ! (clone $pair)->where('role', 'assistant')->exists()) {
                $metadata['attachments'] = app(Attachments::class)->consume($owner, $term, $id, $request, $context['attachmentIds']);
                $metadata['intakeJob'] = app(IntakeJobs::class)->enqueue($owner, $term, $id, $request, $context['attachmentIds']);
                (clone $pair)->where('role', 'user')->update(['metadata' => json_encode($context + [
                    'attachments' => $metadata['attachments'],
                ], JSON_THROW_ON_ERROR)]);
            }
            DB::table(self::MESSAGES)->insertOrIgnore(['chat_id' => $id, 'request_id' => $request, 'ordinal' => $user->ordinal + 1,
                'role' => 'assistant', 'content' => $text, 'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'created_at' => now()]);

            return $this->message($pair->where('role', 'assistant')->first());
        });
    }
}
