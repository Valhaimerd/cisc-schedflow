<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\PlacementConflicts;
use Carbon\CarbonImmutable;

class LanguageCalendar
{
    private const MONTHS = [
        'january|jan|enero', 'february|feb|pebrero', 'march|mar|marso', 'april|apr|abril',
        'may|mayo', 'june|jun|hunyo', 'july|jul|hulyo', 'august|aug|agosto',
        'september|sept|sep|setyembre|septiyembre', 'october|oct|oktubre', 'november|nov|nobyembre', 'december|dec|disyembre',
    ];

    /** Return a date hint and the remaining text for protected catalog-code lookup. */
    public static function extract(string $text, ?int $weekday): array
    {
        $month = '(?:'.implode('|', self::MONTHS).')';
        $date = '\d{1,2}(?:st|nd|rd|th)?';
        $year = '(?:,?\s+\d{4})?';
        $pattern = '/\b(?:tomorrow|bukas|today|ngayon|\d{4}-\d{1,2}-\d{1,2}|\d{1,2}\/\d{1,2}(?:\/\d{2,4})?'
            .'|'.$month.'\.?\s+'.$date.$year.'|'.$date.'\s+(?:ng\s+)?'.$month.$year.')\b/iu';
        preg_match_all($pattern, $text, $matches);
        $phrases = array_map('mb_strtolower', $matches[0]);
        if ($weekday !== null && preg_match('/\b(?:next|susunod na)\b/iu', $text)) {
            $phrases[] = 'next_weekday';
        }
        $phrase = match (count($phrases)) {
            0 => null,
            1 => match ($phrases[0]) {
                'bukas' => 'tomorrow', 'ngayon' => 'today', default => $phrases[0],
            },
            default => 'ambiguous',
        };

        return [$phrase, preg_replace($pattern, ',', $text)];
    }

    public function resolve(array $snapshot, array $intent, string $sentAt): array
    {
        $phrase = $intent['datePhrase'] ?? null;
        if ($phrase === null) {
            return $intent;
        }
        $today = CarbonImmutable::parse($sentAt, AcademicHorizon::TIMEZONE)->setTimezone(AcademicHorizon::TIMEZONE)->startOfDay();
        $from = $snapshot['startsOn'] ?? null;
        $until = $snapshot['endsOn'] ?? null;
        $day = $intent['day'] ?? null;
        $date = match ($phrase) {
            'today' => $today->toDateString(),
            'tomorrow' => $today->addDay()->toDateString(),
            'next_weekday' => $day === null ? null : $today->addDays((7 + $day - ($today->dayOfWeekIso - 1)) % 7 ?: 7)->toDateString(),
            default => $this->absoluteDate($phrase, $from, $until),
        };
        $weekday = PlacementConflicts::weekdayForDate($date);
        $reason = null;
        if ($weekday === null || ($day !== null && $day !== $weekday) || ! $from || ! $until) {
            $reason = 'invalid_date';
        } elseif (! PlacementConflicts::dateInTerm($date, (object) ['starts_on' => $from, 'ends_on' => $until])) {
            $reason = 'outside_term';
        }
        if ($reason !== null) {
            unset($intent['date']);
            $intent['intent'] = 'clarify';
            $intent['clarify'] ??= $reason;

            return $intent;
        }

        return array_replace($intent, ['date' => $date, 'day' => $weekday]);
    }

    private function absoluteDate(string $phrase, ?string $from, ?string $until): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $phrase)) {
            return $phrase;
        }
        foreach (self::MONTHS as $index => $aliases) {
            if (! preg_match('/\b(?:'.$aliases.')\b/u', $phrase)
                || ! preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?\b/u', $phrase, $day)) {
                continue;
            }
            $monthDay = sprintf('%02d-%02d', $index + 1, $day[1]);
            if (preg_match('/\b(\d{4})\b/u', $phrase, $year)) {
                return $year[1].'-'.$monthDay;
            }
            if (! $from || ! $until) {
                return null;
            }
            // A month/day with no year belongs to the selected semester, including terms spanning New Year.
            $first = substr($from, 0, 4).'-'.$monthDay;
            $last = substr($until, 0, 4).'-'.$monthDay;

            return $first < $from ? $last : $first;
        }

        return null;
    }
}
