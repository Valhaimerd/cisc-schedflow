<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\DraftRules;
use App\Scheduling\Tuki\BookingOperations;
use App\Scheduling\Tuki\CardOperations;
use App\Scheduling\Tuki\SectionPlanner;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TukiSectionPlannerTest extends TukiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installIntakeFixture();
        $this->travelTo(now()->setDate(2026, 11, 15));
        DB::statement('create table scheduling.term_faculty (term_id text, name text, active integer, id text, cisc integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        foreach ([
            ['teacher', 'Fictional Faculty', true],
            ['lab-teacher', 'Fictional Lab Faculty', true],
        ] as [$id, $name, $cisc]) {
            DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => $id, 'name' => $name, 'active' => true, 'cisc' => $cisc]);
        }
    }

    private function term(): object
    {
        return (object) [
            'id' => self::TERM, 'academic_year_start' => 2026, 'semester' => 1, 'revision' => 8,
            'starts_on' => '2026-08-01', 'ends_on' => '2026-12-31', 'calendar_confirmed' => true,
            'early_close_on' => '2026-12-01', 'finalized_at' => null,
        ];
    }

    private function fixture(bool $blockLabs = false): array
    {
        $term = $this->term();
        $state = app(ClassSetupWrites::class)->state($term);
        $catalog = app(ClassCatalog::class)->forTerm($term, $state['setup']);
        $state = app(CardOperations::class)->apply($term, $state, 'build_class', [
            'id' => 'lecture', 'subjectId' => 'curriculum:itcc41', 'sectionId' => 'bsit1a', 'facultyId' => 'teacher',
            'labs' => [['id' => 'lab', 'subjectId' => 'curriculum:itcc41a', 'facultyId' => 'lab-teacher']],
        ]);
        $class = static fn (string $id, string $label, string $subject, int $duration, string $section = 'BSIT 1A') => [
            'id' => $id, 'label' => $label, 'subject' => $subject, 'mode' => 'schedule',
            'section' => $section, 'sectionId' => ClassCatalog::key(str_replace(' ', '', $section)),
            'instructor' => 'Fictional Partner Faculty', 'parts' => [$duration], 'students' => null,
        ];
        $state['cards'][] = $class('tennis', 'PE 31', 'Movement Competency Training', 120) + [
            'subjectId' => 'curriculum:pe31', 'externalSubject' => true,
            'externalVenue' => ['id' => 'external:tennis yard', 'name' => 'Tennis Yard'],
        ];
        $state['cards'][] = $class('internal-external', 'GEC 11', 'Understanding the Self', 180) + [
            'subjectId' => 'curriculum:gec11', 'externalSubject' => true, 'roomId' => 'g1',
            'components' => ['faculty' => '', 'subject' => 'curriculum:gec11', 'section' => 'bsit1a'],
        ];
        $state['cards'][] = $class('unconfirmed', 'PE 32', 'Exercise-Based Fitness Activities', 120) + [
            'externalSubject' => true, 'externalVenue' => ['id' => 'external:field', 'name' => 'Campus Field'],
        ];
        $state['cards'][] = array_replace($class('other-class', 'IT Other', 'Other section lesson', 120, 'BSIT 1B'), [
            'instructor' => 'Fictional Faculty',
        ]);
        $state['entries'] = [
            ['id' => 'tennis-confirmed', 'cardId' => 'tennis', 'part' => 0, 'roomId' => 'external:tennis yard', 'day' => 0, 'start' => 7],
            ['id' => 'other-section', 'cardId' => 'other-class', 'part' => 0, 'roomId' => 'g1', 'day' => 0, 'start' => 9],
        ];
        if ($blockLabs) {
            foreach (app(ClassCatalog::class)->rooms() as $roomId => $label) {
                if (! str_contains($label, 'Laboratory')) {
                    continue;
                }
                foreach (range(0, 6) as $day) {
                    $id = "full-$roomId-$day";
                    $state['cards'][] = array_replace($class($id, $id, 'Fixed lab commitment', 720, ''), [
                        'sectionId' => '', 'instructor' => '', 'roomId' => $roomId,
                    ]);
                    $state['entries'][] = ['id' => $id, 'cardId' => $id, 'part' => 0, 'roomId' => $roomId, 'day' => $day, 'start' => 7];
                }
            }
        }

        return app(DraftRules::class)->schedule($state, $state, $catalog, $term);
    }

    public function test_section_search_accounts_for_fixed_tennis_yard_internal_external_and_an_unknown_commitment(): void
    {
        $state = $this->fixture();
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode($state, JSON_THROW_ON_ERROR)]);
        $planner = app(SectionPlanner::class);
        $result = $planner->plan($this->term(), $state, 'bsit1a');
        $again = $planner->plan($this->term(), $state, 'BSIT 1A');

        $this->assertSame(8, $result['revision']);
        $this->assertSame('BSIT 1A', $result['section']);
        $this->assertCount(5, $result['requestedParts']);
        $this->assertContains('Tennis Yard', array_column($result['fixed'], 'roomLabel'));
        $this->assertSame(['unconfirmed'], array_column($result['unknownExternal'], 'cardId'));
        $this->assertSame($result['options'], $again['options']);
        $this->assertNotEmpty($result['options']);
        foreach ($result['options'] as $option) {
            $this->assertSame([4, 1, 3], [$option['placed'], $option['alreadyPlaced'], $option['newlyPlaced']]);
            $this->assertSame(['unconfirmed'], array_column($option['outstanding'], 'cardId'));
            $candidate = $state;
            foreach ($option['operations'] as $operation) {
                $candidate = app(BookingOperations::class)->apply($this->term(), $candidate, $operation['name'], $operation['input']);
            }
            $this->assertSame($state['entries'], array_slice($candidate['entries'], 0, 2));
            $entries = array_column($candidate['entries'], null, 'cardId');
            $this->assertSame('g1', $entries['internal-external']['roomId']);
            $this->assertStringContainsString('Laboratory', $entries['lab']['roomLabel']);
        }
        $this->assertEquals($state, app(ClassSetupWrites::class)->state($this->term()));
        $this->assertSame(0, DB::table('scheduling.tuki_proposals')->count());
    }

    public function test_no_free_lab_leaves_the_complete_package_outstanding_with_reasons(): void
    {
        $state = $this->fixture(true);
        $result = app(SectionPlanner::class)->plan($this->term(), $state, 'BSIT 1A');
        $option = $result['options'][0];

        $this->assertSame([2, 1, 1], [$option['placed'], $option['alreadyPlaced'], $option['newlyPlaced']]);
        $this->assertSame(['internal-external'], array_column(array_column($option['operations'], 'input'), 'cardId'));
        $reasons = array_column($option['outstanding'], 'reason', 'cardId');
        $this->assertCount(3, $reasons);
        $this->assertStringContainsString('lab', $reasons['lecture']);
        $this->assertStringContainsString('lab', $reasons['lab']);
        $this->assertStringContainsString('off-map', $reasons['unconfirmed']);
    }

    public function test_empty_and_locked_schedules_are_accounted_for_without_creating_bookings(): void
    {
        $planner = app(SectionPlanner::class);
        $empty = $planner->plan($this->term(), [], 'BSIT 1A');
        $this->assertSame([], $empty['requestedParts']);
        $this->assertSame([], $empty['options'][0]['operations']);

        $state = array_replace($this->fixture(), ['locked' => true]);
        $locked = $planner->plan($this->term(), $state, 'BSIT 1A');
        $option = $locked['options'][0];
        $this->assertSame([1, 1, 0], [$option['placed'], $option['alreadyPlaced'], $option['newlyPlaced']]);
        $this->assertSame([], $option['operations']);
        $this->assertCount(4, $option['outstanding']);
        $this->assertStringContainsString('Unlock the schedule', array_column($option['outstanding'], 'reason', 'cardId')['lecture']);
        $this->assertSame(['unconfirmed'], array_column($locked['unknownExternal'], 'cardId'));
    }

    public function test_semester_search_combines_sections_against_one_timetable_and_keeps_fixed_entries(): void
    {
        $state = $this->fixture();
        $other = array_column($state['cards'], null, 'id')['other-class'];
        $state['cards'][] = array_replace($other, ['id' => 'other-unplaced', 'label' => 'IT Other 2']);
        $term = $this->term();
        $planner = app(SectionPlanner::class);
        $semester = $planner->planSemester($term, $state);
        $separateCoverage = $planner->plan($term, $state, 'BSIT 1A')['options'][0]['placed']
            + $planner->plan($term, $state, 'BSIT 1B')['options'][0]['placed'];

        $this->assertNull($semester['section']);
        $this->assertCount(3, $semester['options']);
        $this->assertCount(7, $semester['requestedParts']);
        $this->assertSame($state['entries'], $semester['fixed']);
        $this->assertSame(6, $separateCoverage);
        $this->assertGreaterThan(0, $semester['evaluatedSlots']);
        foreach ($semester['options'] as $option) {
            $this->assertSame([6, 2, 4], [$option['placed'], $option['alreadyPlaced'], $option['newlyPlaced']]);
            $candidate = $state;
            foreach ($option['operations'] as $operation) {
                $candidate = app(BookingOperations::class)->apply($term, $candidate, $operation['name'], $operation['input']);
            }
            $this->assertSame($state['entries'], array_slice($candidate['entries'], 0, 2));
            $this->assertSame(['unconfirmed'], array_column($option['outstanding'], 'cardId'));
        }
        $this->assertSame(0, DB::table('scheduling.drafts')->count());
        $this->assertSame(0, DB::table('scheduling.tuki_proposals')->count());
    }

    public function test_stopped_semester_returns_known_coverage_and_accounts_for_every_unchecked_part(): void
    {
        $state = $this->fixture();
        $stopCalls = 0;
        $stopped = app(SectionPlanner::class)->planSemester($this->term(), $state, function () use (&$stopCalls): bool {
            $stopCalls++;

            return true;
        });
        $option = $stopped['options'][0];

        $this->assertSame(1, $stopCalls);
        $this->assertTrue($stopped['searchLimited']);
        $this->assertSame('stopped', $stopped['searchStopReason']);
        $this->assertEquals($state['entries'], $stopped['fixed']);
        $this->assertSame([], $option['operations']);
        $this->assertSame([2, 2, 0], [$option['placed'], $option['alreadyPlaced'], $option['newlyPlaced']]);
        $this->assertCount(4, $option['outstanding']);
        $reasons = array_column($option['outstanding'], 'reason', 'cardId');
        $this->assertStringContainsString('stopped', $reasons['lecture']);
        $this->assertStringContainsString('stopped', $reasons['lab']);
        $this->assertStringContainsString('off-map', $reasons['unconfirmed']);
    }

    public function test_stopping_a_semester_search_retains_its_validated_partial_option(): void
    {
        $state = $this->fixture();
        $stopped = app(SectionPlanner::class)->planSemester($this->term(), $state, static fn (bool $completedAttempt): bool => $completedAttempt);
        $option = $stopped['options'][0];

        $this->assertSame('stopped', $stopped['searchStopReason']);
        $this->assertCount(1, $stopped['options']);
        $this->assertSame($state['entries'], $stopped['fixed']);
        $this->assertEqualsCanonicalizing(['lecture', 'lab', 'internal-external'], array_column(array_column($option['operations'], 'input'), 'cardId'));
        $this->assertSame(count($stopped['requestedParts']), $option['placed'] + count($option['outstanding']));
        $this->assertSame(['unconfirmed'], array_column($option['outstanding'], 'cardId'));
        $this->assertSame(0, DB::table('scheduling.drafts')->count());
    }

    public function test_semester_can_return_three_explicit_moves_and_keep_every_other_booking(): void
    {
        $state = $this->fixture();
        $existing = array_column($state['cards'], null, 'id')['other-class'];
        foreach (range(2, 3) as $index) {
            $cardId = "movable-class-$index";
            $state['cards'][] = array_replace($existing, ['id' => $cardId, 'label' => "IT Example $index"]);
            $state['entries'][] = DraftRules::placementDisplay($state['cards'][array_key_last($state['cards'])]) + [
                'id' => "movable-entry-$index", 'cardId' => $cardId, 'part' => 0,
                'roomId' => 'g2', 'roomLabel' => 'CISC Room 2', 'day' => $index + 3, 'start' => 16.0, 'end' => 18.0,
            ];
        }
        $term = $this->term();
        $ids = ['other-section', 'movable-entry-2', 'movable-entry-3'];
        $planner = app(SectionPlanner::class);
        $plan = $planner->planSemester($term, $state, movableBookingIds: $ids);
        $default = $planner->planSemester($term, $state);
        $before = array_column($state['entries'], null, 'id');
        $this->assertSame($ids, $plan['movableBookingIds']);
        $this->assertSame($state['entries'], $plan['fixed']);
        foreach ($default['options'] as $option) {
            $this->assertSame([], $option['moves']);
        }
        $quiet = $plan['options'][0];
        $option = collect($plan['options'])->first(fn (array $option) => count($option['moves']) === 3);
        $this->assertSame([], $quiet['moves']);
        $this->assertNotNull($option);
        $this->assertSame([7, 4, 3], [$option['placed'], $option['alreadyPlaced'], $option['newlyPlaced']]);
        $this->assertSame($quiet['placed'], $option['placed']);
        $this->assertSame($ids, array_column(array_column($option['moves'], 'before'), 'id'));
        $this->assertCount(3, array_filter($option['operations'], fn (array $op) => $op['name'] === 'move_placement'));
        $candidate = array_replace($before, array_column(array_column($option['moves'], 'after'), null, 'id'));
        foreach (array_filter($option['operations'], fn (array $op) => $op['name'] === 'place_part') as $operation) {
            $candidate[] = $operation['input'] + ['id' => 'fixture-'.$operation['input']['cardId']];
        }
        $rules = app(DraftRules::class);
        $catalog = app(ClassCatalog::class)->forTerm($term, $state['setup']);
        $valid = $rules->schedule(['cards' => $state['cards'], 'entries' => array_values($candidate)], $state, $catalog, $term);
        $this->assertSame($before['tennis-confirmed'], $valid['entries'][0]);
        $candidate['movable-entry-3'] = $before['movable-entry-3'];
        $restored = $rules->schedule(['cards' => $state['cards'], 'entries' => array_values($candidate)], $state, $catalog, $term);
        $this->assertCount(7, $restored['entries']);
        $this->assertSame($before['movable-entry-3'], array_column($restored['entries'], null, 'id')['movable-entry-3']);
        $this->assertSame(0, DB::table('scheduling.drafts')->count());
        $this->assertSame(0, DB::table('scheduling.tuki_proposals')->count());

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Choose eligible mapped class bookings');
        $planner->planSemester($term, $state, movableBookingIds: ['tennis-confirmed']);
    }
}
