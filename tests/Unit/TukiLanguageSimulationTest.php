<?php

namespace Tests\Unit;

use App\Scheduling\Tuki\LanguageSimulation;
use Tests\TestCase;

class TukiLanguageSimulationTest extends TestCase
{
    private function snapshot(): array
    {
        $fixture = json_decode(file_get_contents(__DIR__.'/../Fixtures/TukiLanguage/world.json'), true, flags: JSON_THROW_ON_ERROR);
        $cards = [];
        $entries = [];
        foreach ($fixture['cards'] as $row) {
            $card = ['id' => $row['id'], 'mode' => $row['mode'], 'label' => $row['code'], 'section' => $row['section'], 'subject' => 'Fixture'];
            if ($row['id'] === 'lab-a') {
                $card['lab'] = ['baseSection' => 'BSIT 2A', 'lectureId' => 'lecture-a', 'groupId' => '2B'];
            }
            $cards[] = $card;
            $entries[] = ['id' => $row['booking'], 'cardId' => $row['id'], 'roomLabel' => $fixture['rooms'][$row['roomId']], 'part' => 0]
                + $card + $row;
        }

        return ['cards' => $cards, 'entries' => $entries, 'view' => 'draft'];
    }

    public function test_simulation_preserves_booking_duration_and_detects_an_overlap_starting_halfway_through(): void
    {
        $sim = app(LanguageSimulation::class);
        $snapshot = $this->snapshot();
        $request = ['intent' => 'feasibility', 'day' => 1, 'start' => 9.5];
        $free = $sim->evaluate($snapshot, $request, 'lecture-a');
        $this->assertSame('simulated', $free['status']);
        $this->assertSame('booking-a', $free['arguments']['bookingId']);
        $this->assertEquals(11.5, $free['arguments']['end']);
        $this->assertSame('g3', $free['arguments']['roomId']);
        $snapshot['entries'][1]['roomId'] = 'g3';
        $snapshot['entries'][1]['day'] = 1;
        $snapshot['entries'][1]['start'] = 11;
        $this->assertSame('conflict', $sim->evaluate($snapshot, $request, 'lecture-a')['reason']);
    }

    public function test_approximate_code_or_conflicting_selection_cannot_produce_a_resolved_booking(): void
    {
        $sim = app(LanguageSimulation::class);
        $snapshot = $this->snapshot();
        foreach (['IT 59' => 'unconfirmed_code', 'IT 95A' => 'selection_mismatch'] as $code => $reason) {
            $result = $sim->evaluate($snapshot, ['intent' => 'move', 'code' => $code, 'day' => 2], 'lecture-a');
            $this->assertSame($reason, $result['reason']);
            $this->assertEmpty($result['arguments']);
            $this->assertNotEmpty($result['options']);
        }
        $scope = $sim->evaluate($snapshot, ['intent' => 'batch_move', 'bulk' => true, 'section' => 'BSIT 2A', 'component' => 'lecture', 'excludeCodes' => ['IT 95'], 'period' => 'morning'], 'lecture-a');
        $this->assertSame(['booking-c'], $scope['arguments']['bookingIds']);
    }

    public function test_dictated_choices_and_invalid_exclusions_are_never_silently_resolved(): void
    {
        $sim = app(LanguageSimulation::class);
        $snapshot = $this->snapshot();
        $choices = $sim->evaluate($snapshot, ['intent' => 'clarify', 'clarify' => 'section-or-group', 'asTyped' => 'two B'], null);
        $this->assertSame('unconfirmed_section', $choices['reason']);
        $this->assertSame(['booking-b', 'booking-lab'], array_column($choices['options'], 'bookingId'));
        $this->assertEmpty($choices['arguments']);
        $excluded = $sim->evaluate($snapshot, ['intent' => 'batch_move', 'section' => 'BSIT 2A', 'component' => 'lecture', 'excludeCodes' => ['IT 59']], null);
        $this->assertSame('unconfirmed_code', $excluded['reason']);
        $this->assertEmpty($excluded['arguments']);
        $room = $sim->evaluate($snapshot, ['intent' => 'move', 'room' => 'CISC Room 99'], 'lecture-a');
        $this->assertSame('unconfirmed_room', $room['reason']);
        $section = $sim->evaluate($snapshot, ['intent' => 'move', 'section' => 'BSIT 2C'], 'lecture-a');
        $this->assertSame('selection_mismatch', $section['reason']);
        $this->assertEmpty($section['arguments']);
    }

    public function test_assessment_checks_even_without_a_date_require_a_confirmed_calendar(): void
    {
        $sim = app(LanguageSimulation::class);
        $snapshot = $this->snapshot();
        $snapshot['calendarConfirmed'] = false;
        $blocked = $sim->evaluate($snapshot, ['intent' => 'feasibility', 'start' => 13], 'quiz-a');
        $this->assertSame('blocked', $blocked['status']);
        $this->assertSame('unconfirmed_calendar', $blocked['reason']);
        $this->assertEmpty($blocked['arguments']);
        $weekly = $sim->evaluate($snapshot, ['intent' => 'feasibility', 'start' => 13], 'lecture-a');
        $this->assertSame('slot_checked', $weekly['reason']);
        $snapshot['cards'][0]['roomId'] = 'g3';
        $locked = $sim->evaluate($snapshot, ['intent' => 'feasibility', 'room' => 'CISC Room 2'], 'lecture-a');
        $this->assertSame('required_room', $locked['reason']);
    }
}
