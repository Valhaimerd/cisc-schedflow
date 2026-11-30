<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\AcademicHorizon;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TermCalendarTest extends TestCase
{
    public function test_academic_year_rolls_over_in_manila_and_keeps_all_next_year_terms(): void
    {
        $before = Carbon::parse('2027-07-31 15:59:59 UTC');
        $after = $before->copy()->addSecond();

        $this->assertSame([2026, 3], AcademicHorizon::current($before));
        $this->assertSame([2027, 1], AcademicHorizon::current($after));
        $this->assertSame([2027, 1], AcademicHorizon::current(Carbon::parse('2027-08-01 00:00:00 Asia/Manila')));
        $this->assertSame([2026, 2], AcademicHorizon::current(Carbon::parse('2027-01-01 00:00:00 Asia/Manila')));
        $this->assertSame(['2028-06-01', '2028-07-31'], AcademicHorizon::dates(2027, 3));
    }
}
