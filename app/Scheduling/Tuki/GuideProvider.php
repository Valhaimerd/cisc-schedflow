<?php

namespace App\Scheduling\Tuki;

use Laravel\Ai\Streaming\Events\TextDelta;
use Throwable;

class GuideProvider
{
    public function answer(array $guides, ?callable $onText = null): ?array
    {
        $model = config('tuki.gemini_model');
        if (blank($model) || blank(config('ai.providers.gemini.key'))) {
            return null;
        }

        $current = array_values(array_filter($guides, fn ($guide) => $guide['status'] === 'current'));
        if ($current === []) {
            return null;
        }

        $prompt = json_encode(['guides' => array_map(fn ($guide) => [
            'heading' => $guide['heading'], 'excerpt' => $guide['excerpt'],
        ], $current)], JSON_THROW_ON_ERROR);
        $agent = new GuideAgent;
        try {
            $options = ['provider' => 'gemini', 'model' => $model, 'timeout' => config('tuki.timeout')];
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
            // Transport errors can contain credentials.
            abort(503, 'Tuki could not finish the provider reply. Retry this message. Local record lookups are available.');
        }
        abort_if(trim($response->text) === '', 503, 'The provider returned an empty reply. Retry this message.');

        return ['text' => trim($response->text), 'usage' => [
            'inputTokens' => $response->usage->inputTokens ?: null,
            'outputTokens' => $response->usage->outputTokens ?: null,
            'contextEstimate' => (int) ceil(strlen($agent->instructions().$prompt) / 4),
            'remainingQuota' => null,
        ]];
    }
}
