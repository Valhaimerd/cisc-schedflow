<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TukiLanguageFixtureTest extends TestCase
{
    public function test_equivalent_requests_share_an_oracle_and_held_out_requests_have_distinct_wording(): void
    {
        $load = fn ($name) => json_decode(file_get_contents(__DIR__."/../Fixtures/TukiLanguage/$name.json"), true, flags: JSON_THROW_ON_ERROR);
        $bookings = array_column($load('world')['cards'], 'booking');
        $development = $load('development');
        $holdout = $load('holdout');
        $seen = [];
        foreach ([$development, $holdout] as $group => $cases) {
            $coverage = [];
            foreach ($cases as $case) {
                $this->assertSame(['en', 'fil', 'mix'], array_keys($case['utterances']));
                $this->assertCount(3, array_unique($case['utterances']));
                foreach ($case['utterances'] as $utterance) {
                    $this->assertNotSame('', trim($utterance));
                    if ($group === 0) {
                        $seen[$utterance] = true;
                    } else {
                        $this->assertArrayNotHasKey($utterance, $seen);
                    }
                }
                $expected = $case['expected'];
                $this->assertNotEmpty($expected['intent']);
                $this->assertNotEmpty($expected['fields']);
                $this->assertSame([], $expected['permittedScheduleDiff']);
                if ($expected['target']) {
                    $this->assertContains($expected['target'], $bookings);
                }
                if ($expected['intent'] === 'clarify') {
                    $this->assertNull($expected['target']);
                    $this->assertNotEmpty($expected['clarify']);
                }
                $coverage[] = $case['acceptance'];
            }
            $this->assertEqualsCanonicalizing(['007-A', '007-B', '007-C', '007-D'], array_values(array_unique($coverage)));
        }
        $byId = array_column($development, 'expected', 'id');
        $this->assertSame($byId['slot']['fields'], $byId['move']['fields']);
        $this->assertNotSame($byId['slot']['intent'], $byId['move']['intent']);
        $this->assertTrue($byId['prohibition']['fields']['prohibitMove']);
        $this->assertNotSame($byId['pick-second']['intent'], $byId['stale-second']['intent']);
    }
}
