<?php

namespace App\Scheduling;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AcademicHorizon
{
    public const TIMEZONE = 'Asia/Manila';

    public static function current(DateTimeInterface $now): array
    {
        $campus = Carbon::instance($now)->copy()->setTimezone(self::TIMEZONE);

        return match (true) {
            $campus->month >= 8 => [$campus->year, 1],
            $campus->month >= 6 => [$campus->year - 1, 3],
            default => [$campus->year - 1, 2],
        };
    }

    public static function dates(int $year, int $semester): array
    {
        return match ($semester) {
            1 => ["$year-08-01", "$year-12-31"],
            2 => [($year + 1).'-01-01', ($year + 1).'-05-31'],
            3 => [($year + 1).'-06-01', ($year + 1).'-07-31'],
        };
    }

    public function ensureThrough(DateTimeInterface $now): void
    {
        [$currentYear] = self::current($now);
        $rows = [];

        foreach (range($currentYear - 1, $currentYear + 1) as $year) {
            foreach ([1, 2, 3] as $semester) {
                [$start, $end] = self::dates($year, $semester);
                $rows[] = [
                    'academic_year_start' => $year, 'semester' => $semester,
                    'starts_on' => $start, 'ends_on' => $end, 'early_close_on' => substr($end, 0, 8).'01',
                ];
            }
        }

        DB::table('scheduling.terms')->insertOrIgnore($rows);
    }

    public function find(string $id): object
    {
        abort_unless(Str::isUuid($id), 404);

        return DB::table('scheduling.terms')->where('id', $id)->first() ?? abort(404);
    }

    public function isPublic(object $term): bool
    {
        [$year, $semester] = self::current(now());

        return $term->academic_year_start >= $year - 1
            && [$term->academic_year_start, $term->semester] <= [$year, $semester];
    }

    public static function status(object $term): array
    {
        $date = now(self::TIMEZONE)->toDateString();
        $closed = $term->finalized_at !== null || $date > $term->ends_on;

        return [
            'id' => $term->id, 'year' => (int) $term->academic_year_start, 'semester' => (int) $term->semester,
            'startsOn' => $term->starts_on, 'endsOn' => $term->ends_on,
            'confirmed' => (bool) $term->calendar_confirmed, 'closed' => $closed,
            'canFinalize' => ! $closed && $term->calendar_confirmed && $date >= $term->early_close_on,
        ];
    }
}
