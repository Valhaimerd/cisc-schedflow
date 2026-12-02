<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\PilotAgent;
use Illuminate\Support\Facades\DB;

class TukiLanguageWorkflowTest extends TukiLanguageTestCase
{
    public function test_unmatched_code_shows_original_spelling_and_actual_booking_choices(): void
    {
        $reply = $this->languageSend($this->newChat(), 'Move it59 to Thursday.');
        $this->assertStringContainsString('“it59”', $reply['content']);
        $this->assertStringContainsString('1. IT 95', $reply['content']);
        $this->assertStringNotContainsString('IT 53', $reply['content']);
        $this->assertSame('unconfirmed_code', $reply['metadata']['interpretation']['reason']);
        $this->assertEmpty($reply['metadata']['interpretation']['arguments']);
    }

    public function test_multilingual_questions_commands_and_uncertainties_through_chat(): void
    {
        config(['tuki.pilot_term' => self::TERM, 'tuki.gemini_model' => 'synthetic', 'ai.providers.gemini.key' => 'test-only']);
        PilotAgent::fake(['feasibility', 'feasibility', 'feasibility', 'move', 'move', 'move'])->preventStrayPrompts();
        $before = $this->scheduleDigest();
        foreach ($this->scenarioData('development') as $case) {
            if ($case['acceptance'] === '007-D') {
                continue;
            }
            foreach ($case['utterances'] as $lang => $text) {
                $reply = $this->languageSend($this->newChat(), $text, $case['context']['selection']);
                $actual = $reply['metadata']['interpretation'];
                $expected = $case['expected'];
                $this->assertSame($lang, $actual['language'], $text);
                $this->assertSame($expected['intent'], $actual['intent'], $text);
                $this->assertSame($expected['target'], $actual['arguments']['bookingId'] ?? null, $text);
                foreach ($expected['fields'] as $key => $value) {
                    if (in_array($key, ['day', 'start', 'roomId', 'prohibitMove', 'excludeCodes', 'period', 'component', 'section'], true)) {
                        $this->assertEquals($value, $actual['arguments'][$key] ?? $actual[$key] ?? null, $text);
                    }
                }
                $this->assertSame($text, DB::table('scheduling.tuki_messages')->where('request_id', $reply['requestId'])->where('role', 'user')->value('content'));
            }
        }
        PilotAgent::assertPromptedTimes(6);
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_answering_a_time_clarification_preserves_the_original_booking_and_weekday(): void
    {
        $chat = $this->newChat();
        $before = $this->scheduleDigest();
        $question = $this->languageSend($chat, 'Move this lecture to Friday at 9.');
        $this->assertSame('missing_time', $question['metadata']['interpretation']['reason']);
        $reply = $this->languageSend($chat, '9 AM', replyTo: $question['requestId']);
        $arguments = $reply['metadata']['interpretation']['arguments'];
        $this->assertSame('booking-a', $arguments['bookingId']);
        $this->assertSame(4, $arguments['day']);
        $this->assertEquals(9, $arguments['start']);
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_provider_disagreement_requires_clarification_and_preferences_are_chat_scoped(): void
    {
        config(['tuki.pilot_term' => self::TERM, 'tuki.gemini_model' => 'synthetic', 'ai.providers.gemini.key' => 'test-only']);
        PilotAgent::fake(['move'])->preventStrayPrompts();
        $chat = $this->newChat();
        $reply = $this->languageSend($chat, 'Would Tuesday at 9:30 AM work for this lecture?');
        $this->assertSame('confirm_intent', $reply['metadata']['interpretation']['reason']);
        $this->languageSend($chat, 'English please');
        $reply = $this->languageSend($chat, 'Huwag ilipat sa Martes, tingnan lang.');
        $this->assertSame('en', $reply['metadata']['interpretation']['language']);
        $other = $this->languageSend($this->newChat(), 'Huwag ilipat sa Martes, tingnan lang.');
        $this->assertSame('fil', $other['metadata']['interpretation']['language']);
    }
}
