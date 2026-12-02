<?php

namespace Tests\Unit;

use App\Scheduling\Tuki\LanguageCalendar;
use App\Scheduling\Tuki\SchedulingUtterance;
use PHPUnit\Framework\TestCase;

class TukiLanguageCalendarTest extends TestCase
{
    private function resolve(string $message, string $sentAt, array $calendar = []): array
    {
        $parsed = (new SchedulingUtterance)->parse($message);

        return (new LanguageCalendar)->resolve($calendar + ['startsOn' => '2026-08-01', 'endsOn' => '2026-12-31'], $parsed, $sentAt);
    }

    public function test_relative_dates_follow_the_message_in_manila_even_on_replay(): void
    {
        $message = 'Ilipat ang pagsusulit bukas nang ala-una ng hapon.';
        $before = $this->resolve($message, '2026-12-02T15:59:59Z');
        $this->assertSame(['2026-12-03', 3, 13, 'assessment'], [$before['date'], $before['day'], $before['start'], $before['component']]);
        $this->assertSame('2026-12-04', $this->resolve($message, '2026-12-02T16:00:00Z')['date']);
        $this->assertSame($before, $this->resolve($message, '2026-12-02T23:59:59+08:00'));
        $this->assertSame('2026-12-11', $this->resolve('Move the quiz next Friday', '2026-12-04T00:00:00+08:00')['date']);
    }

    public function test_dates_are_valid_checked_against_real_term_bounds_and_keep_catalog_codes(): void
    {
        $clock = '2026-12-02T23:59:00+08:00';
        foreach (['December 31', 'Disyembre 31, 2026', '31 ng Disyembre', '2026-12-31'] as $date) {
            $parsed = $this->resolve("Move the IT 95 quiz to $date.", $clock);
            $this->assertSame('2026-12-31', $parsed['date'], $date);
            $this->assertSame('IT 95', $parsed['code'], $date);
            $this->assertNull($this->resolve("Move the quiz to $date", $clock)['code']);
        }
        $this->assertSame('outside_term', $this->resolve('Move this exam to December 31', $clock, ['endsOn' => '2026-12-29'])['clarify']);
        $this->assertSame('outside_term', $this->resolve('Move tomorrow', '2026-12-31T08:00:00+08:00')['clarify']);
        $this->assertSame('invalid_date', $this->resolve('Move this quiz on 2026-11-31', $clock)['clarify']);
        $this->assertSame('invalid_date', $this->resolve('Move this quiz on 03/04', $clock)['clarify']);
        $this->assertSame('invalid_date', $this->resolve('Move Monday December 31', $clock)['clarify']);
        $this->assertSame('invalid_date', $this->resolve('Move it tomorrow or December 10', $clock)['clarify']);
        $weekly = $this->resolve('Move the class to Friday', $clock);
        $this->assertSame(4, $weekly['day']);
        $this->assertArrayNotHasKey('date', $weekly);
        $once = $this->resolve('Move the class for tomorrow only', $clock);
        $this->assertTrue($once['oneDay']);
        $this->assertSame('2026-12-03', $once['date']);
    }
}
