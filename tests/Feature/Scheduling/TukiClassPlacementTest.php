<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\DraftRules;
use App\Scheduling\Tuki\ClassPlacement;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TukiClassPlacementTest extends TukiTestCase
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
    }

    private function state(bool $conflicts = false, bool $facultyConflict = false): array
    {
        $term = $this->term();
        $state = app(ClassSetupWrites::class)->state($term);
        $catalog = app(ClassCatalog::class)->forTerm($term, $state['setup']);
        $base = ['mode' => 'schedule', 'subject' => 'Research Methods', 'label' => 'IT 95', 'section' => 'BSIT 2A',
            'sectionId' => 'bsit2a', 'instructor' => 'Fictional instructor', 'students' => null];
        $state['cards'] = [
            ['id' => 'lecture', 'parts' => [90, 90]] + $base,
            array_replace($base, ['id' => 'other-section', 'section' => 'BSIT 2B', 'sectionId' => 'bsit2b', 'parts' => [90]]),
            array_replace($base, ['id' => 'lab', 'section' => 'BSIT 2A Lab A', 'parts' => [90],
                'lab' => ['lectureId' => 'lecture', 'baseSection' => 'BSIT 2A', 'groupId' => '2A']]),
        ];
        $entry = fn (string $id, string $cardId, int $part, string $roomId, int $day, float $start) => compact('id', 'cardId', 'part', 'roomId', 'day', 'start');
        $entries = [
            $entry('meeting-a', 'lecture', 0, 'g3', 0, 9),
            $entry('meeting-b', 'lecture', 1, 'g3', 2, 9),
            $entry('meeting-c', 'other-section', 0, 'g2', 0, 10.5),
            $entry('meeting-lab', 'lab', 0, 'g3', 3, 11),
        ];
        if ($conflicts) {
            $blocked = [
                [$entry('room3-busy', 'room3-block', 0, 'g3', 1, 9.5), 30, 'Visitor A'],
                [$entry('room1-busy', 'room1-block', 0, 'g1', 1, 10.5), 30, 'Visitor B'],
            ];
            if ($facultyConflict) {
                $blocked[] = [$entry('teacher-busy', 'teacher-block', 0, 'g2', 1, 11), 30, 'Fictional instructor'];
            }
            foreach ($blocked as $index => [$placement, $duration, $instructor]) {
                $entries[] = $placement;
                $state['cards'][] = array_replace($base, [
                    'id' => $placement['cardId'], 'parts' => [$duration], 'section' => 'Visiting Group '.$index,
                    'sectionId' => 'visitor-'.$index, 'instructor' => $instructor,
                ]);
            }
        }

        return app(DraftRules::class)->schedule(['cards' => $state['cards'], 'entries' => $entries], $state, $catalog, $term);
    }

    private function command(array $overrides = []): array
    {
        return array_replace(['cardId' => 'lecture', 'part' => 0, 'bookingId' => 'meeting-a',
            'roomId' => 'g3', 'day' => 1, 'start' => 9.5, 'fixedRoom' => true], $overrides);
    }

    public function test_time_only_preview_preserves_siblings_and_database(): void
    {
        $state = $this->state();
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode($state, JSON_THROW_ON_ERROR)]);
        DB::table('scheduling.releases')->insert(['id' => 'released', 'term_id' => self::TERM, 'working_revision' => 7, 'entries' => '[]']);
        $before = DB::table('scheduling.drafts')->where('term_id', self::TERM)->value('state');

        $preview = app(ClassPlacement::class)->simulate($this->term(), $state, $this->command());

        $this->assertSame('ready', $preview['status']);
        $this->assertSame($state['entries'][0], $preview['before']);
        $this->assertEquals(array_replace($preview['before'], ['day' => 1, 'start' => 9.5, 'end' => 11]), $preview['after']);
        $this->assertSame(array_slice($state['entries'], 1), array_slice($preview['state']['entries'], 1));
        $this->assertSame($state['cards'], $preview['state']['cards']);
        $this->assertSame($before, DB::table('scheduling.drafts')->where('term_id', self::TERM)->value('state'));
        $this->assertEquals(8, DB::table('scheduling.terms')->where('id', self::TERM)->value('revision'));
        $this->assertEquals(7, DB::table('scheduling.releases')->where('id', 'released')->value('working_revision'));
    }

    public function test_a_feasible_wrong_section_move_and_an_extra_lab_move_fail_scope_validation(): void
    {
        $state = $this->state();
        $placement = app(ClassPlacement::class);
        $right = $placement->simulate($this->term(), $state, $this->command());
        $wrong = $placement->simulate($this->term(), $state, $this->command(['cardId' => 'other-section', 'part' => 0, 'bookingId' => 'meeting-c', 'roomId' => 'g2']));
        $withLab = $placement->simulate($this->term(), $right['state'], $this->command(['cardId' => 'lab', 'bookingId' => 'meeting-lab', 'day' => 4]));

        foreach ([$wrong['state'], $withLab['state']] as $candidate) {
            try {
                $placement->assertScope($state, $candidate, $right['command']);
                $this->fail('A wrong-scope candidate passed.');
            } catch (HttpExceptionInterface $error) {
                $this->assertSame(422, $error->getStatusCode());
            }
        }
    }

    public function test_alternatives_use_the_whole_meeting_and_honor_fixed_constraints(): void
    {
        $placement = app(ClassPlacement::class);
        $state = $this->state(conflicts: true);
        $command = $this->command(['fixedRoom' => false]);
        $result = $placement->simulate($this->term(), $state, $command);
        $this->assertSame('blocked', $result['status']);
        $options = array_column($result['options'], 'after');
        $this->assertContains('g2', array_column($options, 'roomId'));
        $this->assertNotContains('g1', array_column($options, 'roomId'));
        $this->assertNotEmpty(array_filter($options, fn (array $option) => $option['roomId'] === 'g3' && $option['start'] === 10.0));

        $fixed = $placement->simulate($this->term(), $state, $this->command());
        $this->assertSame(['g3'], array_column(array_column($fixed['options'], 'after'), 'roomId'));
        $this->assertEmpty($placement->simulate($this->term(), $state, $this->command(['fixedTime' => true]))['options']);
        $busy = $placement->simulate($this->term(), $this->state(conflicts: true, facultyConflict: true), $this->command());
        $this->assertNotContains(10.0, array_column(array_column($busy['options'], 'after'), 'start'));
    }

    public function test_preview_obeys_ordinary_placement_locks_and_standard_card_eligibility(): void
    {
        $term = $this->term();
        $placement = app(ClassPlacement::class);
        $state = $this->state();

        $locked = $placement->simulate($term, array_replace($state, ['locked' => true]), $this->command());
        $this->assertSame('blocked', $locked['status']);
        $this->assertStringContainsString('Unlock the schedule', $locked['reason']);
        $this->assertEmpty($locked['options']);

        $unplaced = array_shift($state['entries']);
        $state['entries'] = array_values(array_filter($state['entries'], fn (array $entry) => $entry['cardId'] !== $unplaced['cardId']));
        $state['cards'][0]['standardTemplate'] = true;
        $state['cards'][0]['instructor'] = '';
        $template = $placement->simulate($term, $state, $this->command(['bookingId' => null]));
        $this->assertSame('blocked', $template['status']);
        $this->assertStringContainsString('Assign faculty', $template['reason']);
    }

    public function test_a_no_op_is_detected_without_changing_sibling_data(): void
    {
        $state = $this->state();
        $placement = app(ClassPlacement::class);
        $result = $placement->simulate($this->term(), $state, $this->command(['day' => 0, 'start' => 9]));
        $this->assertSame('unchanged', $result['status']);
        $this->assertSame($state, $result['state']);
    }

    public function test_unplaced_part_gets_stable_booking_id_and_foreign_card_is_rejected(): void
    {
        $placement = app(ClassPlacement::class);
        $state = $this->state();
        array_shift($state['entries']);
        $result = $placement->simulate($this->term(), $state, $this->command(['bookingId' => null]));
        $this->assertSame('ready', $result['status']);
        $this->assertNull($result['before']);
        $this->assertSame('placement-lecture-0', $result['after']['id']);
        $this->assertSame($state['entries'], array_slice($result['state']['entries'], 0, -1));

        $this->expectException(HttpExceptionInterface::class);
        $placement->simulate($this->term(), $state, $this->command(['cardId' => 'card-from-other-term']));
    }
}
