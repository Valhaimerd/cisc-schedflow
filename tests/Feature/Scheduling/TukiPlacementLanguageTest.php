<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassCatalog;
use App\Scheduling\Tuki\LanguageAnswer;
use Illuminate\Support\Facades\DB;

class TukiPlacementLanguageTest extends TukiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 15));
        DB::statement('create table scheduling.term_faculty (term_id text, name text, active integer, id text, cisc integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
    }

    private function snapshot(array $parts = [90]): array
    {
        $state = ['cards' => [
            ['id' => 'class-a', 'mode' => 'schedule', 'subject' => 'Research Methods', 'label' => 'IT 95',
                'section' => 'BSIT 3A', 'sectionId' => 'bsit3a', 'instructor' => 'Fictional instructor', 'students' => null, 'parts' => $parts],
        ], 'entries' => [], 'setup' => app(ClassCatalog::class)->defaults(), 'locked' => false,
            'externalLocked' => false, 'suspensions' => []];

        return $state + [
            'termId' => self::TERM, 'view' => 'draft', 'revision' => 8, 'startsOn' => '2026-08-01', 'endsOn' => '2026-12-31',
            'draftState' => $state,
            'termRecord' => (object) ['id' => self::TERM, 'academic_year_start' => 2026, 'semester' => 1, 'revision' => 8,
                'starts_on' => '2026-08-01', 'ends_on' => '2026-12-31', 'calendar_confirmed' => true,
                'early_close_on' => '2026-12-01', 'finalized_at' => null],
        ];
    }

    private function ask(array $snapshot, string $question, ?array $earlier = null, ?string $selection = 'class-a'): array
    {
        $memory = ['sentAt' => '2026-11-15T10:00:00+08:00'];
        if ($earlier) {
            $memory += ['previous' => $earlier + ['requestId' => 'previous'], 'replyTo' => 'previous'];
        }

        return app(LanguageAnswer::class)->answer(self::OWNER, $snapshot, $question, $selection, $memory);
    }

    public function test_unplaced_class_questions_offer_the_slot_and_a_bound_confirmation_is_explicit(): void
    {
        $snapshot = $this->snapshot();
        $checked = $this->ask($snapshot, 'Would this class fit in Room 3 on Tuesday at 10 AM?');
        $preview = $checked['metadata']['interpretation'];
        $this->assertSame('slot_checked', $preview['reason']);
        $this->assertFalse($preview['explicitStage']);
        $this->assertNull($preview['before']);
        $this->assertSame('placement-class-a-0', $preview['after']['id']);
        $this->assertEquals(11.5, $preview['after']['end']);
        $confirmed = $this->ask($snapshot, 'Put it there.', $checked)['metadata']['interpretation'];
        $this->assertTrue($confirmed['explicitStage']);
        $this->assertSame($preview['placementCommand'], $confirmed['placementCommand']);

        $stale = $this->ask(array_replace($snapshot, ['revision' => 9]), 'Put it there.', $checked)['metadata']['interpretation'];
        $this->assertSame('stale-options', $stale['reason']);
        $this->assertArrayNotHasKey('placementCommand', $stale);
    }

    public function test_explicit_slot_choice_is_bound_to_the_actual_offer(): void
    {
        $snapshot = $this->snapshot();
        $blocker = ['id' => 'room-blocker', 'mode' => 'schedule', 'subject' => 'Visitor', 'label' => 'Visitor',
            'section' => 'Visiting Group', 'sectionId' => 'visiting', 'instructor' => 'Another instructor', 'students' => null, 'parts' => [30]];
        $snapshot['cards'][] = $blocker;
        $snapshot['entries'][] = array_replace($blocker, ['id' => 'blocked-slot', 'cardId' => $blocker['id'], 'part' => 0,
            'roomId' => 'g1', 'roomLabel' => 'CISC Room 3', 'day' => 1, 'start' => 10.5, 'end' => 11]);
        $snapshot['draftState']['cards'] = $snapshot['cards'];
        $snapshot['draftState']['entries'] = $snapshot['entries'];
        $blocked = $this->ask($snapshot, 'Would this class fit in Room 3 on Tuesday at 10 AM?');
        $this->assertSame('placement_blocked', $blocked['metadata']['interpretation']['reason'], $blocked['content']);
        $alternatives = $blocked['metadata']['interpretation']['placementOptions'];
        $this->assertCount(2, $alternatives);
        $this->assertSame('g2', $alternatives[0]['command']['roomId']);
        $selected = $this->ask($snapshot, 'Use option 1.', $blocked)['metadata']['interpretation'];
        $this->assertTrue($selected['explicitStage']);
        $this->assertSame($alternatives[0]['command'], $selected['placementCommand']);
        $compound = $this->ask($snapshot, 'Use option 1, and move the other section.', $blocked)['metadata']['interpretation'];
        $this->assertFalse($compound['explicitStage']);

        $fixed = $this->ask($snapshot, 'Check if this class can keep Room 3 on Tuesday at 10 AM.');
        $fixedOptions = $fixed['metadata']['interpretation']['placementOptions'];
        $this->assertCount(1, $fixedOptions);
        $this->assertSame('g1', $fixedOptions[0]['command']['roomId']);
    }

    public function test_time_only_change_keeps_the_existing_room(): void
    {
        $snapshot = $this->snapshot();
        $initial = $this->ask($snapshot, 'Place this class in Room 3 on Monday at 9 AM.');
        $entry = $initial['metadata']['interpretation']['after'];
        $snapshot['entries'][] = $entry;
        $snapshot['draftState']['entries'][] = $entry;
        $move = $this->ask($snapshot, 'Keep the room, just change the time to Tuesday at 9:30 AM.')['metadata']['interpretation'];
        $this->assertTrue($move['explicitStage']);
        $this->assertSame('g1', $move['placementCommand']['roomId']);
        $this->assertTrue($move['placementCommand']['fixedRoom']);
        $this->assertSame(1, $move['placementCommand']['day']);
        $this->assertEquals(9.5, $move['after']['start']);
        $this->assertEquals(11, $move['after']['end']);
    }

    public function test_exact_class_part_and_explicit_instruction_do_not_choose_a_sibling_implicitly(): void
    {
        $snapshot = $this->snapshot([90, 90]);
        $ambiguous = $this->ask($snapshot, 'Place IT 95 BSIT 3A on Tuesday at 10 AM in Room 3.', selection: null)['metadata']['interpretation'];
        $this->assertSame('clarify', $ambiguous['status']);
        $this->assertArrayNotHasKey('placementCommand', $ambiguous);
        $choice = $this->ask($snapshot, 'Place IT 95 BSIT 3A part 2 on Tuesday at 10 AM in Room 3.', selection: null)['metadata']['interpretation'];
        $this->assertTrue($choice['explicitStage']);
        $this->assertSame(1, $choice['placementCommand']['part']);
        $negative = $this->ask($snapshot, 'Don’t place this class part 2 on Tuesday at 10 AM in Room 3. Check only.')['metadata']['interpretation'];
        $this->assertFalse($negative['explicitStage']);
    }
}
