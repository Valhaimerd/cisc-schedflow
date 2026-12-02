<?php

namespace App\Scheduling\Tuki;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Ai\Streaming\Events\TextDelta;
use Throwable;

class PilotProvider
{
    // Only reviewed questions and explicitly constructed factual categories may leave the server.
    private const QUESTIONS = [
        'What does Publish do?', 'Why can’t I remove IT 95?', "Why can't I remove IT 95?",
        'What blocks removing this card?', 'Which card did I select?', 'What about my last selection?',
    ];

    // These synthetic sentences contain no names, identifiers or conversation history.
    public function classify(string $owner, string $term, string $text): ?array
    {
        if ($term !== config('tuki.pilot_term') || ! config('tuki.gemini_model') || ! in_array($text, [
            'Would Tuesday at 9:30 AM work for this lecture?',
            'Puwede ba sa Martes ng alas-nuwebe y medya ng umaga itong lektura?',
            'Check mo kung free sa Tuesday, 9:30 AM, para sa lecture na ’to.',
            'Move this lecture to Tuesday at 9:30 AM.',
            'Ilipat ang lekturang ito sa Martes, alas-nuwebe y medya ng umaga.',
            'I-move mo itong lecture sa Tuesday at 9:30 AM.',
        ], true)) {
            return null;
        }
        $this->admit($owner);
        $agent = new PilotAgent(classify: true);
        try {
            $response = $agent->prompt($text, provider: 'gemini', model: config('tuki.gemini_model'), timeout: config('tuki.timeout'));
        } catch (Throwable) {
            abort(503, 'The pilot interpreter could not finish. Retry this message.');
        }

        return ['intent' => strtolower(trim($response->text)), 'usage' => ['inputTokens' => $response->usage->inputTokens ?: null,
            'outputTokens' => $response->usage->outputTokens ?: null, 'contextEstimate' => (int) ceil(strlen($agent->instructions().$text) / 4), 'remainingQuota' => null]];
    }

    private function admit(string $owner): void
    {
        $key = 'tuki-pilot-hour:'.$owner;
        $admission = Cache::lock($key.':admit', 3);
        abort_unless($admission->get(), 429, 'Another pilot request is starting. Retry shortly.');
        try {
            abort_if(RateLimiter::tooManyAttempts($key, max(1, config('tuki.requests_per_hour'))), 429, 'The hourly pilot request budget is exhausted. Retry after the window resets.');
            RateLimiter::hit($key, 3600);
        } finally {
            $admission->release();
        }
    }

    public function answer(string $owner, string $term, string $question, array $memory, ?array $card, array $guides, ?callable $onText = null): ?array
    {
        if ($term !== config('tuki.pilot_term') || ! config('tuki.gemini_model') || ! in_array($question, self::QUESTIONS, true)) {
            return null;
        }
        // Omit all user-entered labels, names, IDs, transcripts and free text from outbound evidence.
        if ($card && (($card['label'] ?? '') !== 'IT 95' || ($card['section'] ?? '') !== 'BSIT 3A')) {
            return null;
        }
        $past = [];
        foreach ($memory['recent'] as $message) {
            if (in_array($message->content, self::QUESTIONS, true)) {
                $past[] = ['turn' => (int) $message->ordinal, 'question' => $message->content];
            }
        }
        $facts = $card ? ['selected' => 'IT 95, BSIT 3A', 'placed' => ! empty($card['placements']),
            'linkedAssessment' => ! empty($card['dependants']), 'activeInstructor' => $card['facultyActive'] ?? null] : null;
        $prompt = json_encode(['question' => $question, 'recent' => $past, 'earlierChoiceTurn' => $memory['choice']['ordinal'] ?? null,
            'card' => $facts, 'guides' => array_map(fn ($guide) => ['heading' => $guide['heading'],
                'status' => $guide['status'], 'excerpt' => $guide['excerpt']], $guides)], JSON_THROW_ON_ERROR);
        $agent = new PilotAgent;
        $estimate = (int) ceil(strlen($agent->instructions().$prompt) / 4);
        abort_if($estimate > 1800, 422, 'This question exceeds the pilot context budget.');
        $this->admit($owner);
        try {
            $options = ['provider' => 'gemini', 'model' => config('tuki.gemini_model'), 'timeout' => config('tuki.timeout')];
            if ($onText) {
                $response = $agent->stream($prompt, ...$options);
                foreach ($response as $event) {
                    if ($event instanceof TextDelta) {
                        $onText($event->delta);
                    }
                }
            } else {
                $response = $agent->prompt($prompt, ...$options);
            }
        } catch (Throwable) {
            // Transport errors may contain the prompt or credentials. Keep them out of logs and responses.
            abort(503, 'Tuki could not finish the provider reply. Retry this message. Local record and guide lookups are available.');
        }
        abort_if(trim($response->text) === '', 503, 'The provider returned an empty reply. Retry this message.');

        return ['text' => mb_substr(trim($response->text), 0, 2000), 'usage' => [
            'inputTokens' => $response->usage->inputTokens ?: null, 'outputTokens' => $response->usage->outputTokens ?: null,
            'contextEstimate' => $estimate, 'remainingQuota' => null]];
    }
}
