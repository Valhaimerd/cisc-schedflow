<?php

namespace App\Scheduling;

use Carbon\CarbonImmutable;

class PlacementConflicts
{
    public static function dateInTerm(?string $date, object $term, ?int $day = null): bool
    {
        if ($date === null || $date < $term->starts_on || $date > $term->ends_on) {
            return false;
        }
        $weekday = self::weekdayForDate($date);

        return $weekday !== null && ($day === null || $weekday === $day);
    }

    /** Monday is zero, as in the scheduling grid. */
    public static function weekdayForDate(?string $date): ?int
    {
        if ($date === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            return null;
        }
        [$year, $month, $dateOfMonth] = array_map(intval(...), explode('-', $date));
        if (! checkdate($month, $dateOfMonth, $year)) {
            return null;
        }

        return CarbonImmutable::parse($date, AcademicHorizon::TIMEZONE)->dayOfWeekIso - 1;
    }

    public static function check(array $entries): void
    {
        foreach ($entries as $index => $left) {
            for ($i = 0; $i < $index; $i++) {
                $right = $entries[$i];
                $conflict = self::between($left, $right);
                if ($conflict !== null) {
                    $date = $right['date'] ?? $left['date'] ?? null;
                    $day = $date ? CarbonImmutable::parse($date, AcademicHorizon::TIMEZONE)->format('l, M j, Y')
                        : ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$right['day']];
                    abort(422, sprintf('%s has a conflicting booking for %s in %s on %s, %s–%s.', $conflict,
                        $right['subject'], $right['roomLabel'], $day, self::time($right['start']), self::time($right['end'])));
                }
            }
        }
    }

    public static function between(array $left, array $right): ?string
    {
        if ($left['mode'] !== $right['mode'] || $left['day'] !== $right['day']
            || $left['start'] >= $right['end'] || $right['start'] >= $left['end']
            || (! empty($left['date']) && ! empty($right['date']) && $left['date'] !== $right['date'])) {
            return null;
        }

        return self::resource($left, $right);
    }

    private static function time(float $hour): string
    {
        $minutes = (int) round($hour * 60);

        return sprintf('%d:%02d %s', (intdiv($minutes, 60) + 11) % 12 + 1, $minutes % 60, $minutes < 720 ? 'AM' : 'PM');
    }

    private static function resource(array $left, array $right): ?string
    {
        if ($left['roomId'] === $right['roomId']) {
            return $right['roomLabel'] ?? 'This venue';
        }
        $a = ClassCatalog::key($left['lab']['baseSection'] ?? $left['section']);
        $b = ClassCatalog::key($right['lab']['baseSection'] ?? $right['section']);
        if ($a !== '' && $a === $b && (empty($left['lab']) || empty($right['lab'])
            || ClassCatalog::key($left['section']) === ClassCatalog::key($right['section']))) {
            return $left['lab']['baseSection'] ?? $left['section'];
        }
        foreach (['instructor', 'proctor'] as $field) {
            $name = $left[$field] ?? '';
            if ($name !== '' && in_array(ClassCatalog::key($name), [ClassCatalog::key($right['instructor']), ClassCatalog::key($right['proctor'] ?? '')], true)) {
                return $name;
            }
        }

        return null;
    }
}
