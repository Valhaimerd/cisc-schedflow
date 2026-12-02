<?php

namespace Tests\Unit;

use App\Scheduling\Tuki\SchedulingUtterance;
use PHPUnit\Framework\TestCase;

class SchedulingUtteranceTest extends TestCase
{
    public function test_equivalent_development_requests_preserve_intent_and_explicit_fields(): void
    {
        $interpreter = new SchedulingUtterance;
        $cases = json_decode(file_get_contents(__DIR__.'/../Fixtures/TukiLanguage/development.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($cases as $case) {
            foreach ($case['utterances'] as $lang => $message) {
                $parsed = $interpreter->parse($message);
                $context = $case['id'].'/'.$lang;
                $this->assertNotNull($parsed, $context);
                $this->assertSame($lang, $parsed['language'], $context);
                if (! in_array($case['expected']['intent'], ['clarify', 'pending_decision'])) {
                    $this->assertSame($case['expected']['intent'], $parsed['intent'], $context);
                }
                foreach (['day', 'section', 'prohibitMove', 'excludeCodes', 'ordinal', 'period', 'component'] as $field) {
                    if (isset($case['expected']['fields'][$field])) {
                        $this->assertSame($case['expected']['fields'][$field], $parsed[$field], $context);
                    }
                }
            }
        }
    }

    public function test_language_preferences_and_unresolved_identifiers(): void
    {
        $parser = new SchedulingUtterance;
        $this->assertSame('en', $parser->parse('Ilipat sa Martes. English please.')['preference']);
        $this->assertSame('fil', $parser->parse('Move this lecture.', 'fil')['language']);
        $this->assertSame('IT 59', $parser->parse('Move IT 59')['code']);
        $this->assertSame('it59', $parser->parse('Move it59')['asTyped']);
        $this->assertSame('meridiem', $parser->parse('Ilipat sa alas-siyete')['clarify']);
        $this->assertNull($parser->parse('What does Publish do?'));
        $this->assertNull($parser->parse('Why can’t I remove IT 95?'));
        $this->assertSame(13.5, $parser->parse('Move it Friday 1:30pm')['start']);
        $this->assertNull($parser->parse('Move it Friday 1:30pm')['code']);
        $this->assertSame('meridiem', $parser->parse('Move the lecture Friday at 8')['clarify']);
        $this->assertSame('room', $parser->parse('Move this lecture to Room Annex')['clarify']);
    }

    public function test_explicit_lab_group_references_keep_their_scope(): void
    {
        $parser = new SchedulingUtterance;
        $third = $parser->parse('Move IT 51A lab for BSIT 2Ay to Thursday at 1 PM.');
        $this->assertSame('BSIT 2AY', $third['section']);
        $this->assertSame('IT 51A', $third['code']);
        $unavailable = $parser->parse('Move IT 51A lab for BSIT 2Az to Thursday at 1 PM.');
        $this->assertSame('BSIT 2AZ', $unavailable['section']);
        $label = $parser->parse('Move IT 51A Laby to Thursday at 1 PM.');
        $this->assertSame('y', $label['labGroup']);
        $this->assertSame('lab', $label['component']);
    }
}
