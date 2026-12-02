<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\PendingReviewState;
use App\Scheduling\Tuki\ReadAnswer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class TukiLanguageContinuityTest extends TukiLanguageTestCase
{
    private function requestLectureOptions(string $chat): array
    {
        $reply = $this->languageSend($chat, 'Move the IT 95 lecture to Tuesday at 9:30 AM.', null);
        $this->assertSame(['booking-a', 'booking-b'], array_column($reply['metadata']['interpretation']['options'], 'bookingId'));

        return $reply;
    }

    private function pendingReview(): void
    {
        $this->app->instance(PendingReviewState::class, new class extends PendingReviewState
        {
            public function exists(string $owner): bool
            {
                return true;
            }
        });
    }

    public static function continuityCases(): iterable
    {
        $scenarios = json_decode(file_get_contents(__DIR__.'/../../Fixtures/TukiLanguage/development.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($scenarios as $case) {
            if ($case['acceptance'] === '007-D') {
                foreach ($case['utterances'] as $language => $text) {
                    yield $case['id'].'.'.$language => [$case, $language, $text];
                }
            }
        }
    }

    #[DataProvider('continuityCases')]
    public function test_labeled_continuity_scenarios(array $case, string $language, string $text): void
    {
        $chat = $this->newChat();
        $prior = null;
        if (isset($case['context']['options'])) {
            $prior = $this->requestLectureOptions($chat);
            if ($case['id'] === 'stale-second') {
                DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');
            }
        } elseif ($case['context']['pending'] ?? false) {
            $prior = $this->languageSend($chat, 'Move this lecture to Tuesday at 9:30 AM.');
            $this->pendingReview();
        }
        $before = $this->scheduleDigest();
        $reply = $this->languageSend($chat, $text, $case['context']['selection'], replyTo: $prior['requestId'] ?? null);
        $result = $reply['metadata']['interpretation'];
        $expected = $case['expected'];
        $this->assertSame($language, $result['language']);
        $this->assertSame($expected['target'], $result['arguments']['bookingId'] ?? null);
        if ($expected['clarify']) {
            $this->assertSame($expected['clarify'], $result['reason']);
        } else {
            $this->assertSame('simulated', $result['status']);
        }
        if ($case['id'] === 'quiz-date') {
            $this->assertSame($expected['fields']['date'], $result['arguments']['date']);
            $this->assertEquals($expected['fields']['start'], $result['arguments']['start']);
        }
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_choose_in_another_language_then_correct_the_day_without_losing_the_booking_or_time(): void
    {
        $before = $this->scheduleDigest();
        $chat = $this->newChat();
        $list = $this->requestLectureOptions($chat);
        $pick = $this->languageSend($chat, 'Yung pangalawa.', null, replyTo: $list['requestId']);
        $args = $pick['metadata']['interpretation']['arguments'];
        $this->assertSame('fil', $pick['metadata']['interpretation']['language']);
        $this->assertSame('booking-b', $args['bookingId']);
        $this->assertSame('g2', $args['roomId']);
        $this->assertEquals(9.5, $args['start']);
        $fix = $this->languageSend($chat, 'Thursday pala.', null, replyTo: $pick['requestId']);
        $args = $fix['metadata']['interpretation']['arguments'];
        $this->assertSame('booking-b', $args['bookingId']);
        $this->assertSame(3, $args['day']);
        $this->assertEquals(9.5, $args['start']);
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_a_greeting_preserves_negation_and_a_casual_reply_does_not_reuse_options(): void
    {
        $chat = $this->newChat();
        $before = $this->scheduleDigest();
        $list = $this->requestLectureOptions($chat);
        $this->languageSend($chat, 'Hello!', null);
        $reply = $this->languageSend($chat, 'Use the second one.', null, replyTo: $list['requestId']);
        $this->assertSame('stale-options', $reply['metadata']['interpretation']['reason']);
        $this->assertFalse($reply['metadata']['interpretation']['explicitStage']);

        $question = "Hi, don't move this lecture. Check whether Tuesday at 9:30 AM works.";
        $reply = $this->languageSend($chat, $question);
        $this->assertSame('slot_checked', $reply['metadata']['interpretation']['reason']);
        $this->assertTrue($reply['metadata']['interpretation']['prohibitMove']);
        $this->assertFalse($reply['metadata']['interpretation']['explicitStage']);
        $this->assertDatabaseHas('scheduling.tuki_messages', ['request_id' => $reply['requestId'], 'role' => 'user', 'content' => $question]);
        $this->assertSame($before, $this->scheduleDigest());
    }

    public static function invalidReferences(): array
    {
        return [['revision'], ['another chat'], ['changed selection'], ['superseded'], ['cancelled'], ['another view'], ['missing anchor']];
    }

    #[DataProvider('invalidReferences')]
    public function test_an_old_list_cannot_silently_resolve_a_different_request(string $reason): void
    {
        $chat = $this->newChat();
        $list = $this->requestLectureOptions($chat);
        $selection = null;
        $replyTo = $list['requestId'];
        $view = 'draft';
        switch ($reason) {
            case 'another view':
                DB::table('scheduling.releases')->insert(['id' => 'release-a', 'term_id' => self::TERM, 'working_revision' => $list['metadata']['revision'], 'entries' => '[]', 'draft_checkpoint' => '{}']);
                $view = 'published';
                break;
            case 'missing anchor':
                $replyTo = null;
                break;
            case 'revision':
                DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');
                break;
            case 'another chat':
                $chat = $this->newChat();
                break;
            case 'changed selection':
                $selection = 'lecture-a';
                break;
            case 'superseded':
                $this->languageSend($chat, 'Move the IT 95 lecture to Friday at 11 AM.', null);
                break;
            case 'cancelled':
                $this->languageSend($chat, 'Huwag na.', null, replyTo: $list['requestId']);
                break;
        }
        $before = $this->scheduleDigest();
        $reply = $this->languageSend($chat, 'Yung pangalawa.', $selection, replyTo: $replyTo, view: $view);
        $this->assertContains($reply['metadata']['interpretation']['status'], ['blocked', 'clarify']);
        $this->assertSame('stale-options', $reply['metadata']['interpretation']['reason']);
        $this->assertNull($reply['metadata']['interpretation']['arguments']['bookingId'] ?? null);
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_simulated_pending_allows_availability_but_a_correction_and_cancel_require_the_human_decision(): void
    {
        $before = $this->scheduleDigest();
        $chat = $this->newChat();
        $first = $this->languageSend($chat, 'Move this lecture to Tuesday at 9:30 AM.');
        $this->pendingReview();
        foreach (['Thursday pala.', 'Huwag na.'] as $message) {
            $reply = $this->languageSend($chat, $message, replyTo: $first['requestId']);
            $this->assertSame('blocked', $reply['metadata']['interpretation']['status']);
            $this->assertStringContainsString('Decline', $reply['content']);
        }
        $read = $this->languageSend($chat, 'Check lang kung free sa Tuesday at 9:30 AM.');
        $this->assertSame('slot_checked', $read['metadata']['interpretation']['reason']);
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_quiz_date_retry_keeps_the_receipt_time_and_a_one_day_request_never_rewrites_the_weekly_class(): void
    {
        $before = $this->scheduleDigest();
        $chat = $this->newChat();
        $requestId = (string) Str::uuid();
        $question = 'Ilipat ang pagsusulit na ito bukas nang ala-una ng hapon.';
        $saved = $this->languageSend($chat, $question, 'quiz-a', $requestId);
        $this->assertSame('2026-12-03', $saved['metadata']['interpretation']['arguments']['date']);
        $this->travelTo(Carbon::parse('2026-12-03T00:03:00+08:00'));
        $this->assertSame($saved, $this->languageSend($chat, $question, 'quiz-a', $requestId));
        $new = $this->languageSend($chat, $question, 'quiz-a');
        $this->assertSame('2026-12-04', $new['metadata']['interpretation']['arguments']['date']);
        $oneDay = $this->languageSend($chat, 'Move this class for tomorrow only.');
        $this->assertSame('clarify', $oneDay['metadata']['interpretation']['status']);
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_tomorrow_cannot_place_a_quiz_beyond_the_selected_semester(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31T23:58:00+08:00'));
        $this->withSession(['schedule_registrar.expires' => now()->addHour()->timestamp]);
        $reply = $this->languageSend($this->newChat(), 'Move the quiz to tomorrow at 1 PM.', 'quiz-a');
        $this->assertContains($reply['metadata']['interpretation']['status'], ['blocked', 'clarify']);
        $this->assertNull($reply['metadata']['interpretation']['arguments']['bookingId'] ?? null);
    }

    public function test_interrupted_quiz_reply_retries_using_the_first_received_date(): void
    {
        $chat = $this->newChat();
        $id = (string) Str::uuid();
        $text = 'Move this quiz to tomorrow at 1 PM.';
        $before = $this->scheduleDigest();
        $answers = app(ReadAnswer::class);
        $this->mock(ReadAnswer::class)->shouldReceive('compose')->once()
            ->andThrow(new ServiceUnavailableHttpException(null, 'Interrupted'));
        $this->postJson($this->base()."/chats/$chat/messages", [
            'requestId' => $id, 'text' => $text, 'selection' => 'quiz-a', 'view' => 'draft',
        ])->assertServiceUnavailable();
        $this->app->instance(ReadAnswer::class, $answers);
        $this->travelTo(Carbon::parse('2026-12-03T00:03:00+08:00'));
        $retry = $this->languageSend($chat, $text, 'quiz-a', $id);
        $this->assertSame('2026-12-03', $retry['metadata']['interpretation']['arguments']['date']);
        $this->getJson($this->base()."/chats/$chat")->assertOk()->assertJsonCount(2, 'messages');
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_room_correction_after_midnight_keeps_the_quiz_date_and_time_already_shown(): void
    {
        $chat = $this->newChat();
        $before = $this->scheduleDigest();
        $preview = $this->languageSend($chat, 'Move this quiz to tomorrow at 1 PM.', 'quiz-a');
        $this->travelTo(Carbon::parse('2026-12-03T00:03:00+08:00'));
        $correction = $this->languageSend($chat, 'CISC Room 2 pala.', 'quiz-a', replyTo: $preview['requestId']);
        $args = $correction['metadata']['interpretation']['arguments'];
        $this->assertSame('booking-quiz', $args['bookingId']);
        $this->assertSame('2026-12-03', $args['date']);
        $this->assertEquals(13, $args['start']);
        $this->assertSame('g2', $args['roomId']);
        $this->assertSame($before, $this->scheduleDigest());
    }

    public function test_unconfirmed_semester_calendar_blocks_a_dated_move(): void
    {
        DB::table('scheduling.terms')->where('id', self::TERM)->update(['calendar_confirmed' => 0]);
        $before = $this->scheduleDigest();
        $reply = $this->languageSend($this->newChat(), 'Move this quiz to tomorrow at 1 PM.', 'quiz-a');
        $this->assertSame('blocked', $reply['metadata']['interpretation']['status']);
        $this->assertSame('unconfirmed_calendar', $reply['metadata']['interpretation']['reason']);
        $this->assertSame($before, $this->scheduleDigest());
    }
}
