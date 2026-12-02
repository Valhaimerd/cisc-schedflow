<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\TermWrites;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Proposals
{
    public const TABLE = 'scheduling.tuki_proposals';

    public function __construct(private TermWrites $writes, private ClassSetupWrites $setup, private ProposalOperations $operations) {}

    public function available(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    public function pending(string $owner, ?string $term = null): ?object
    {
        if (! config('tuki.enabled') && ! $this->available()) {
            return null;
        }

        return DB::table(self::TABLE)->where(['owner_id' => $owner, 'status' => 'pending'])
            ->when($term !== null, fn ($query) => $query->where('term_id', $term))->first();
    }

    public function generation(string $owner): int
    {
        return (int) DB::table(self::TABLE)->where('owner_id', $owner)->max('generation');
    }

    public function admission(string $owner): array
    {
        $last = DB::table(self::TABLE)->where('owner_id', $owner)->orderByDesc('generation')->first(['status', 'generation']);

        return ['generation' => (int) ($last->generation ?? 0), 'pending' => ($last->status ?? null) === 'pending'];
    }

    public function stageReceipt(string $owner, string $term, string $chat, string $request): ?array
    {
        $receipt = DB::table(self::TABLE)->where(['owner_id' => $owner, 'term_id' => $term, 'chat_id' => $chat,
            'stage_request' => $request])->value('stage_receipt');

        return $receipt === null ? null : self::decode($receipt);
    }

    public function stage(string $owner, string $term, string $chat, string $request, int $revision, int $generation, array $command, ?int $turnOrdinal = null): array
    {
        ksort($command);
        $hash = hash('sha256', $this->encode([$term, $chat, $revision, $command]));

        return $this->writes->locked($term, function (object $row) use ($owner, $chat, $request, $revision, $generation, $command, $hash, $turnOrdinal) {
            DB::table('scheduling.tuki_chats')->where(['id' => $chat, 'owner_id' => $owner, 'term_id' => $row->id])->lockForUpdate()->first() ?? abort(404);
            $previous = DB::table(self::TABLE)->where(['owner_id' => $owner, 'stage_request' => $request])->first();
            if ($previous) {
                abort_unless(hash_equals($previous->request_hash, $hash), 409, 'Use a new request for different proposal details.');

                return self::decode($previous->stage_receipt);
            }

            abort_if((int) $row->revision !== $revision, 409, 'The private draft changed. Review the current schedule and ask again.');
            abort_if($this->pending($owner), 409, 'Approve or decline your pending Tuki proposal first.');
            abort_if($this->generation($owner) !== $generation, 409, 'A newer Tuki proposal was staged. Ask again from the current schedule.');
            if ($turnOrdinal !== null) {
                $latest = DB::table('scheduling.tuki_messages')->where(['chat_id' => $chat, 'role' => 'user'])->orderByDesc('ordinal')->first();
                abort_unless($latest && (int) $latest->ordinal === $turnOrdinal && $latest->request_id === $request, 409,
                    'A newer message superseded this request.');
                abort_if(DB::table('scheduling.tuki_messages')->where(['chat_id' => $chat, 'request_id' => $request, 'role' => 'assistant'])->exists(),
                    409, 'This request already has an answer. Ask again to propose a change.');
            }
            $state = $this->setup->state($row);
            $preview = $this->operations->simulate($row, $state, $command);
            abort_unless($preview['status'] === 'ready', 422, $preview['reason'] ?? 'That class already occupies the requested slot.');

            $id = (string) Str::uuid();
            $receipt = ['id' => $id, 'termId' => $row->id, 'chatId' => $chat, 'version' => 1, 'baseRevision' => $revision]
                + Arr::only($preview, ['before', 'after', 'operations']);

            return $this->save($row, $owner, $chat, $request, $hash, $state, $preview['state'], $preview['command'], $receipt);
        });
    }

    /** Stage an already evaluated import under the same term lock used by ordinary proposals. */
    public function stageTransferLocked(object $term, string $owner, string $chat, array $baseline, array $candidate, array $effect): void
    {
        DB::table('scheduling.tuki_chats')->where(['id' => $chat, 'owner_id' => $owner, 'term_id' => $term->id])
            ->lockForUpdate()->first() ?? abort(404);
        abort_if($this->pending($owner), 409, 'Approve or decline your pending Tuki proposal before staging new import rows.');
        $review = $effect['batch']['id'];
        $receipt = $effect['outcome']['proposal'] + ['termId' => $term->id, 'chatId' => $chat,
            'baseRevision' => (int) $term->revision, 'operations' => ['use_import_rows']];
        $candidate['transferEffects'][] = $effect;
        $this->save($term, $owner, $chat, $review, $effect['selection'], $baseline, $candidate,
            ['operation' => 'use_import_rows', 'reviewId' => $review], $receipt);
    }

    public function stagePlan(string $owner, string $term, string $chat, array $selection): array
    {
        $hash = hash('sha256', $this->encode([$term, $chat, $selection]));

        return $this->writes->locked($term, function (object $row) use ($owner, $chat, $selection, $hash) {
            DB::table('scheduling.tuki_chats')->where(['id' => $chat, 'owner_id' => $owner, 'term_id' => $row->id])
                ->lockForUpdate()->first() ?? abort(404);
            $request = $selection['requestId'];
            $previous = DB::table(self::TABLE)->where(['owner_id' => $owner, 'stage_request' => $request])->first();
            if ($previous) {
                abort_unless(hash_equals($previous->request_hash, $hash), 409, 'Use a new request for a different timetable option.');

                return self::decode($previous->stage_receipt);
            }

            abort_if($this->pending($owner), 409, 'Approve or decline your pending Tuki proposal before choosing an option.');
            abort_if(AcademicHorizon::status($row)['closed'], 422, 'This term is closed.');
            $revision = (int) $row->revision;
            abort_unless($revision === (int) $selection['editorRevision'], 409, 'The private draft changed. Ask for new timetable options.');
            $offer = app(Conversations::class)->assistantMetadata($owner, $row->id, $chat, $selection['sourceRequestId']);
            $plan = $offer['planning'] ?? null;
            $version = $plan['version'] ?? null;
            if (($offer['intakeJob']['kind'] ?? null) === 'semester') {
                $job = app(IntakeJobs::class)->read($owner, $row->id, $chat, $offer['intakeJob']['id']);
                abort_unless($job['status'] === 'ready' && $job['kind'] === 'semester', 409, 'These timetable options are no longer ready. Ask for a new semester plan.');
                $plan = $job['result'];
                $version = ['termId' => $row->id, 'revision' => $job['sourceRevision'], 'generation' => $job['proposalGeneration'],
                    'awaitingDecision' => $job['awaitingDecision']];
            }
            abort_if($plan === null || $version === null, 404, 'No timetable offer was recorded for this chat reply.');
            abort_unless($version['termId'] === $row->id && $version['revision'] === $revision
                && $version['generation'] === $this->generation($owner) && ! $version['awaitingDecision'] && empty($version['pending']),
                409, 'These timetable options are out of date. Ask for new options from the current draft.');
            $option = collect($plan['options'])->first(fn (array $option) => $option['id'] === $selection['optionId'])
                ?? abort(404, 'That option was not offered in this reply.');
            $state = $this->setup->state($row);
            $candidate = app(BookingOperations::class)->applyPlan($row, $state, $option['operations'], $plan['requestedParts'],
                $plan['movableBookingIds'] ?? []);
            $command = ['operation' => 'select_timetable_option', 'plan' => ['optionId' => $option['id'], 'section' => $plan['section'],
                'requested' => $plan['requestedParts'], 'outstanding' => $option['outstanding']]];
            $receipt = ['id' => (string) Str::uuid(), 'termId' => $row->id, 'chatId' => $chat, 'version' => 1,
                'baseRevision' => $revision, 'operations' => array_column($option['operations'], 'name')];

            return $this->save($row, $owner, $chat, $request, $hash, $state, $candidate, $command, $receipt);
        });
    }

    private function save(object $term, string $owner, string $chat, string $request, string $hash, array $baseline,
        array $candidate, array $command, array $receipt): array
    {
        DB::table(self::TABLE)->insert([
            'id' => $receipt['id'], 'owner_id' => $owner, 'term_id' => $term->id, 'chat_id' => $chat, 'stage_request' => $request,
            'request_hash' => $hash, 'base_revision' => $term->revision, 'baseline' => $this->encode($baseline),
            'initial' => $this->encode($candidate), 'candidate' => $this->encode($candidate),
            'command' => $this->encode($command), 'stage_receipt' => $this->encode($receipt), 'created_at' => now()->toIso8601String(),
        ]);

        // Read the stored representation so first delivery and reconnect share the same receipt.
        return self::decode(DB::table(self::TABLE)->where('id', $receipt['id'])->value('stage_receipt'));
    }

    public function guard(string $owner, string $term): void
    {
        abort_if($this->pending($owner, $term), 409, 'Approve or decline the pending Tuki proposal for this term first.');
    }

    public function context(?object $pending): ?array
    {
        return $pending ? ['id' => $pending->id, 'version' => (int) $pending->version] : null;
    }

    public static function versionToken(object $proposal): string
    {
        return "proposal-{$proposal->id}-v{$proposal->version}";
    }

    public function assertCurrent(object $proposal, object $term): void
    {
        abort_if((int) $proposal->base_revision !== (int) $term->revision, 409, 'The private draft changed. Review the latest comparison.');
        abort_if(AcademicHorizon::status($term)['closed'], 422, 'This term is closed.');
    }

    public function adjustLocked(object $pending, array $state): object
    {
        $before = self::decode($pending->candidate);
        if (! ProposalDiff::changed($before, $state)) {
            return $pending;
        }
        $old = array_column($before['entries'], null, 'id');
        $new = array_column($state['entries'], null, 'id');
        $operations = [];
        foreach (array_keys($old + $new) as $id) {
            if (($old[$id] ?? null) != ($new[$id] ?? null)) {
                $operations[] = ['before' => $old[$id] ?? null, 'after' => $new[$id] ?? null];
            }
        }
        $adjustments = self::decode($pending->adjustments);
        $cards = array_map(fn ($change) => ['before' => $change['before'], 'after' => $change['current']],
            ProposalDiff::records($before['cards'], $before['cards'], $state['cards']));
        $adjustments[] = ['actor' => 'registrar', 'recordedAt' => now()->toIso8601String(),
            'changes' => $operations, 'cards' => $cards, 'setup' => ProposalDiff::setup($before, $before, $state),
            'subjects' => array_values(array_filter(ProposalDiff::subjects($before, $state), fn ($change) => $change['tuki'] != $change['current']))];
        $update = ['candidate' => $this->encode($state), 'version' => (int) $pending->version + 1,
            'adjustments' => $this->encode($adjustments)];
        abort_unless(DB::table(self::TABLE)->where(['id' => $pending->id, 'version' => $pending->version, 'status' => 'pending'])->update($update) === 1,
            409, 'The candidate changed. Review the latest comparison.');

        return (object) array_replace((array) $pending, $update);
    }

    public static function decode(string $json): array
    {
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }
}
