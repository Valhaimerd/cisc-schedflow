<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\DraftRules;
use App\Scheduling\Tuki\BookingOperations;
use App\Scheduling\Tuki\CardOperations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TukiBookingOperationsTest extends TukiTestCase
{
    private function term(): object
    {
        return (object) [
            'id' => self::TERM, 'academic_year_start' => 2026, 'semester' => 1, 'revision' => 8,
            'starts_on' => '2026-08-01', 'ends_on' => '2026-12-31', 'calendar_confirmed' => true,
            'early_close_on' => '2026-12-01', 'finalized_at' => null,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 15));
        DB::statement('create table scheduling.term_faculty (term_id text, name text, active integer, id text, cisc integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        foreach (['teacher-a' => 'Fictional A', 'teacher-b' => 'Fictional B', 'teacher-c' => 'Fictional C'] as $id => $name) {
            DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => $id, 'name' => $name, 'active' => true, 'cisc' => true]);
        }
    }

    private function validated(array $state): array
    {
        $term = $this->term();

        return app(DraftRules::class)->schedule($state, $state, app(ClassCatalog::class)->forTerm($term, $state['setup']), $term);
    }

    private function expectRejected(string $message, callable $operation): void
    {
        try {
            $operation();
            $this->fail('The operation unexpectedly passed.');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame(422, $error->getStatusCode());
            $this->assertStringContainsString($message, $error->getMessage());
        }
    }

    private function classState(int $duration = 60): array
    {
        $state = app(ClassSetupWrites::class)->state($this->term());
        $card = fn (string $id, int $minutes, string $section) => ['id' => $id, 'parts' => [$minutes], 'mode' => 'schedule',
            'subject' => 'Fictional class '.$id, 'label' => $id, 'section' => $section, 'instructor' => '', 'students' => null];
        $entry = fn (string $id, string $cardId, string $roomId, float $start) => ['part' => 0, 'day' => 0] + compact('id', 'cardId', 'roomId', 'start');
        $state['cards'] = [$card('first', $duration, 'BSIT 2A'), $card('second', 60, 'BSIT 2B'), $card('third', 60, 'BSIT 2C')];
        $state['entries'] = [$entry('first-booking', 'first', 'g3', 8), $entry('second-booking', 'second', 'g2', 13), $entry('third-booking', 'third', 'g2', 14)];

        return $this->validated($state);
    }

    public function test_swap_validates_final_timetable_and_preserves_untouched_booking_and_venue_choice(): void
    {
        $term = $this->term();
        $state = $this->classState();
        $service = app(BookingOperations::class);
        $command = ['firstId' => 'first-booking', 'secondId' => 'second-booking', 'venues' => true];
        $swapped = $service->apply($term, $state, 'swap_bookings', $command);
        $this->assertSame(array_column($state['entries'], 'id'), array_column($swapped['entries'], 'id'));
        $this->assertSame($state['entries'][2], $swapped['entries'][2]);
        $this->assertSame($state['cards'], $swapped['cards']);
        $this->assertSame(['g2', 'g3', 'g2'], array_column($swapped['entries'], 'roomId'));
        $this->assertEquals([13, 8, 14], array_column($swapped['entries'], 'start'));

        $timeOnly = $service->apply($term, $state, 'swap_bookings', array_replace($command, ['venues' => false]));
        $this->assertSame(array_column($state['entries'], 'roomId'), array_column($timeOnly['entries'], 'roomId'));
        $this->assertEquals([13, 8, 14], array_column($timeOnly['entries'], 'start'));

        $tooLong = $this->classState(120);
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode($tooLong, JSON_THROW_ON_ERROR)]);
        $this->expectRejected('conflicting booking', fn () => $service->apply($term, $tooLong, 'swap_bookings', $command));
        $this->assertEquals($tooLong, app(ClassSetupWrites::class)->state($term));
        $this->assertSame(8, (int) DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
    }

    public function test_dated_assessment_uses_the_whole_date_and_bound_venue_and_blocks_unplacing_its_class(): void
    {
        $term = $this->term();
        $cards = app(CardOperations::class);
        $service = app(BookingOperations::class);
        $state = app(ClassSetupWrites::class)->state($term);
        $state = $cards->apply($term, $state, 'build_class', [
            'id' => 'research', 'subjectId' => 'curriculum:it95', 'sectionId' => 'bsit3a', 'facultyId' => 'teacher-a',
        ]);
        $state = $service->apply($term, $state, 'place_part', ['cardId' => 'research', 'part' => 0, 'roomId' => 'g3', 'day' => 0, 'start' => 10]);
        $state = $cards->apply($term, $state, 'build_assessment', [
            'id' => 'quiz', 'sourceCardId' => 'research', 'assessmentType' => 'Quiz', 'venue' => 'Department Hall',
        ]);
        $placement = ['cardId' => 'quiz', 'part' => 0, 'roomId' => 'external:department hall', 'date' => '2026-12-02', 'start' => 11];
        $placed = $service->apply($term, $state, 'place_part', $placement);
        $quiz = $placed['entries'][1];
        $this->assertSame(2, $quiz['day']);
        $this->assertSame('2026-12-02', $quiz['date']);
        $this->assertEquals(12, $quiz['end']);
        $this->assertSame('Department Hall', $quiz['roomLabel']);
        $this->expectRejected('confirmed assessment term', fn () => $service->apply($term, $state, 'place_part',
            array_replace($placement, ['date' => '2027-01-13'])));
        $this->expectRejected('cannot use the selected venue', fn () => $service->apply($term, $state, 'place_part',
            array_replace($placement, ['roomId' => 'g3'])));
        $this->expectRejected('before unplacing its class', fn () => $service->apply($term, $placed, 'unplace', ['bookingId' => 'placement-research-0']));
        $this->expectRejected('Unlock the schedule', fn () => $service->apply($term, array_replace($placed, ['locked' => true]),
            'move_placement', ['bookingId' => $quiz['id'], 'start' => 12]));
        $this->expectRejected('Unlock external sources', fn () => $service->apply($term, array_replace($placed, ['externalLocked' => true]),
            'move_placement', ['bookingId' => $quiz['id'], 'start' => 12]));
        $this->expectRejected('same schedule', fn () => $service->apply($term, $placed, 'swap_bookings', [
            'firstId' => 'placement-research-0', 'secondId' => $quiz['id'], 'venues' => false,
        ]));

        $moved = $service->apply($term, $placed, 'move_placement', ['bookingId' => $quiz['id'], 'date' => '2026-12-03']);
        $this->assertSame(3, $moved['entries'][1]['day']);
        $this->assertSame('2026-12-03', $moved['entries'][1]['date']);
        $this->assertEquals($state, $service->apply($term, $moved, 'unplace', ['bookingId' => $quiz['id']]));
    }

    public function test_unplace_cleans_only_the_removed_bookings_suspension(): void
    {
        $state = $this->classState();
        $state['suspensions'] = [['date' => '2026-11-23', 'placementIds' => ['first-booking', 'second-booking']]];
        $result = app(BookingOperations::class)->apply($this->term(), $state, 'unplace', ['bookingId' => 'first-booking']);
        $this->assertSame(array_slice($state['entries'], 1), $result['entries']);
        $this->assertSame([['date' => '2026-11-23', 'placementIds' => ['second-booking']]], $result['suspensions']);
    }

    public function test_legacy_dangling_suspension_cannot_be_silently_removed_by_an_unrelated_move(): void
    {
        $state = $this->classState();
        $state['suspensions'] = [['date' => '2026-11-23', 'placementIds' => ['legacy-missing-booking']]];
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode($state, JSON_THROW_ON_ERROR)]);
        $this->expectRejected('unrelated class suspension', fn () => app(BookingOperations::class)
            ->apply($this->term(), $state, 'move_placement', ['bookingId' => 'first-booking', 'start' => 9]));
        $this->assertEquals($state, app(ClassSetupWrites::class)->state($this->term()));
    }

    public function test_booking_commands_reject_extra_fields(): void
    {
        $this->expectException(ValidationException::class);
        app(BookingOperations::class)->apply($this->term(), $this->classState(), 'move_placement', [
            'bookingId' => 'first-booking', 'start' => 10, 'end' => 10.5,
        ]);
    }
}
