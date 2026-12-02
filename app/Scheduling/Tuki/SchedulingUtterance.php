<?php

namespace App\Scheduling\Tuki;

/**
 * The local registrar vocabulary. Numeric and catalog references are kept
 * separate from ordinary word aliases and must still pass scoped resolution.
 *
 * @phpstan-type Operation 'move'|'batch_move'|'feasibility'|'clarify'|'cancel'|'correct'|'select_option'|'language'
 * @phpstan-type ParsedIntent array{
 *   intent: Operation, operation: Operation, language: 'en'|'fil'|'mix', preference: string|null,
 *   day: int|null, start: float|int|null, section: string|null, code: string|null, excludeCodes: list<string>,
 *   component: string|null, labGroup: string|null, room: string|null, period: string|null, prohibitMove: bool, bulk: bool,
 *   sameTime: bool, sameRoom: bool, oneDay: bool, datePhrase: string|null, ordinal: int|null,
 *   clarify: string|null, asTyped: string|null, part: int|null, explicitStage: bool,
 *   confirmSlot: bool, fixedRoom: bool, fixedTime: bool
 * }
 */
class SchedulingUtterance
{
    private const WEEK = [
        'monday|lunes', 'tuesday|martes', 'wednesday|miyerkules', 'thursday|huwebes|huebes',
        'friday|biyernes|byernes', 'saturday|sabado', 'sunday|linggo',
    ];

    private const HOURS = [
        'una' => 1, 'dos' => 2, 'tres' => 3, 'kuwatro' => 4, 'kwatro' => 4,
        'singko' => 5, 'sais' => 6, 'siyete' => 7, 'syete' => 7, 'otso' => 8,
        'nuwebe' => 9, 'nwebe' => 9, 'diyes' => 10, 'dyes' => 10, 'onse' => 11, 'dose' => 12,
    ];

    /** @return ParsedIntent|null */
    public function parse(string $text, ?string $preference = null, ?string $clarification = null): ?array
    {
        $words = str_replace(['’', '‘', '–'], ["'", "'", '-'], mb_strtolower(trim($text)));
        $preference = $this->preference($words) ?? $preference;
        $language = $preference ?? $this->detectLanguage($words);
        $bulk = (bool) preg_match('/\b(all|every|lahat|bawat)\b/u', $words);
        $prohibitMove = (bool) preg_match("/\b(don't|do not|never|no changes?|without (?:changing|moving)|wag|huwag|hindi muna|check (?:lang|only)|just check|check only)\b/u", $words);
        $ordinal = $this->ordinal($words);
        $part = preg_match('/\bpart\s+([1-9][0-9]*)\b/u', $words, $partMatch) ? (int) $partMatch[1] - 1 : null;
        $confirmSlot = (bool) preg_match('/^(?:please\s+)?(?:put|place|move)\s+(?:it|this class)\s+there[.!]?$|^(?:ilagay|ilipat)\s+(?:mo\s+)?(?:doon|dyan|diyan)(?:\s+(?:ito|iyan))?[.!]?$/u', $words);
        $direct = '/^(?:(?:please|paki)[- ]+|i-)?(?:move|mvoe|reschedule|shift|relocate|transfer|put|place|schedule|ilipat|ilpat|lipat|pakilipat|pakilipta|ilagay|itakda|itapat)\b/u';
        $timeOnly = (bool) preg_match('/^(?:keep|retain)\s+the\s+(?:same\s+)?room[, ]+\s*(?:just\s+)?change\s+the\s+time\b/u', $words);
        $fieldReply = match ($clarification) {
            'missing_time' => (bool) preg_match('/^(?:(?:at|sa|ng)\s+)?(?:\d{1,2}(?::\d{2})?\s*(?:am|pm)|alas?[-\s]+[\p{L} -]+)[.!]?$/u', $words),
            'unconfirmed_room' => (bool) preg_match('/^(?:cisc\s+)?room\s+(?:one|two|three|\d+)[.!]?$/u', $words),
            'unconfirmed_code' => (bool) preg_match('/^[a-z]{2,9}\s*\d{1,3}[a-z]?[.!]?$/u', $words),
            default => false,
        };
        $days = [];
        foreach (self::WEEK as $index => $aliases) {
            if (preg_match_all('/\b(?:'.$aliases.')\b/u', $words, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as [, $offset]) {
                    $days[$offset] = $index;
                }
            }
        }
        ksort($days);
        $day = $days ? end($days) : null;
        $correct = $fieldReply || (bool) preg_match('/\b(actually|instead|correction|rather|pala|kundi|i mean)\b/u', $words);
        $move = $timeOnly || (bool) preg_match('/\b(move|mvoe|moving|reschedule|shift|relocate|transfer|put|place|schedule|ilipat|ilpat|lipat|pakilipat|pakilipta|ilipta|ilipatng|ilagay|iurong|itakda|itapat|itakbo)\b/u', $words);
        $feasible = (bool) preg_match('/\b(fit|available|free|availability|feasible|check|puwede|pwede|maaari|kasya|bakante|tingnan|suriin)\b/u', $words)
            || (preg_match('/\bwork\b/u', $words) && ($day !== null || ! str_starts_with($words, 'how does ')));
        $cancel = (bool) preg_match('/^\s*(?:cancel(?: it| that)?|never mind|huwag na|wag na|bawi na)\s*[.!]?$/u', $words);
        $remove = (bool) preg_match('/^(?:(?:please|paki)\s*[- ]?)?(?:remove|tanggalin|alisin)\b/u', $words);
        if (preg_match('/^(why|bakit|paano|how|what does|what is|show|list|find)\b/u', $words) && ! $feasible) {
            return null;
        }
        if (! $move && ! $correct && ! $ordinal && ! $remove && ! $cancel && ! $feasible && ! $this->preference($words)) {
            return null;
        }
        // A bare occurrence of "schedule" in an informational request is not a command.
        if ($move && preg_match('/\bschedule\b/u', $words) && ! preg_match('/^(?:(?:please|paki|i-)\s*)?schedule\b/u', $words)
            && ! $feasible && $day === null && ! preg_match('/\b(move|ilipat|reschedule)\b/u', $words)) {
            return null;
        }
        $intent = match (true) {
            $cancel => 'cancel',
            $ordinal !== null => 'select_option',
            $remove => 'clarify',
            $prohibitMove || $feasible => 'feasibility',
            $move && $bulk => 'batch_move',
            $move => 'move',
            $correct => 'correct',
            default => 'language',
        };
        [$datePhrase, $undated] = LanguageCalendar::extract($text, $day);
        [$start, $clockIssue] = $this->clock(mb_strtolower($undated));
        $venueReference = '/\b(?:cisc\s+)?lab(?:oratory)?\s+\d+\b|\bconference room\b/iu';
        $withoutVenue = preg_replace($venueReference, ',', $undated);
        [$code, $section, $excludeCodes, $asTyped] = $this->references(preg_replace('/\bpart\s+\d+\b/iu', ',', $withoutVenue));
        // Keep a stated group label even if the group does not exist. "Labs" is a plural.
        $labGroup = preg_match('/\blab([a-rt-z])\b/iu', $withoutVenue, $match) ? strtolower($match[1]) : null;
        $component = match (true) {
            $labGroup !== null || preg_match('/\b(?:lab(?:oratory)?|laboratoryo)\b/iu', $withoutVenue) => 'lab',
            (bool) preg_match('/\bquiz\b/u', $words) => 'quiz',
            (bool) preg_match('/\b(?:exam|assessment|pagsusulit)\b/u', $words) => 'assessment',
            (bool) preg_match('/\b(?:lectures?|lec|lektura(?:ng)?)\b/u', $words) => 'lecture',
            default => null,
        };
        $room = null;
        $clarify = $remove ? 'remove-or-unplace' : $clockIssue;
        if (preg_match('/\b(?:cisc\s+)?lab(?:oratory)?\s+(\d+)\b/u', $words, $match)) {
            $room = 'CISC Laboratory '.$match[1];
        } elseif (str_contains($words, 'conference room')) {
            $room = 'Conference Room';
        } elseif (preg_match('/\b(?:cisc )?room\s+(one|two|three|[0-9]+)\b/iu', $words, $match)) {
            $number = ['one' => 1, 'two' => 2, 'three' => 3][$match[1]] ?? $match[1];
            $room = 'CISC Room '.$number;
        } elseif (preg_match('/\broom (?:to|too)\b/iu', $text, $match)) {
            $clarify = 'room';
            $asTyped = $match[0];
        } elseif (preg_match('/\b(?:to|in|sa|at|use)\s+(?:the\s+)?(?:cisc\s+)?room\s+([\p{L}\d-]+)/iu', $text, $match)) {
            $room = 'Room '.$match[1];
            $clarify = 'room';
            $asTyped = $room;
        }
        if (preg_match('/\b(?:two|three|four|one)\s+[a-z]\b/iu', $text, $match)) {
            $clarify = 'section-or-group';
            $asTyped = $match[0];
        }
        if (count(array_unique($days)) > 1 && ! $correct && ! preg_match('/,\s*ay\b/u', $words)) {
            $clarify = 'weekday';
        }
        $period = match (true) {
            (bool) preg_match('/\b(?:morning|umaga)\b/u', $words) => 'morning',
            (bool) preg_match('/\b(?:afternoon|hapon)\b/u', $words) => 'afternoon',
            default => null,
        };
        $sameTime = (bool) preg_match('/\b(same time|parehong oras|dating oras)\b/u', $words);
        $sameRoom = $timeOnly || (bool) preg_match('/\b(same (?:room|venue)|(?:keep|retain) the room|dating (?:silid|kuwarto)|parehong silid)\b/u', $words);
        $oneDay = $datePhrase !== null && (bool) preg_match('/\b(lang|lamang|only|just|one.day)\b/u', $words);
        $fixedRoom = $sameRoom || (bool) preg_match('/\b(?:keep|only|retain)\s+(?:the\s+)?(?:cisc\s+)?room\b|\broom\s+\w+\s+only\b/u', $words);
        $fixedTime = $sameTime || (bool) preg_match('/\b(?:exactly|only at|keep the time)\b/u', $words);
        $explicitChoice = $ordinal !== null && (bool) preg_match('/^(?:please\s+)?(?:use|take|apply|place|put|choose|pick|piliin|gamitin)\s+(?:(?:the|ang|yung)\s+)?(?:(?:option|opsyon|choice)\s*#?\d+|(?:first|second|third|una|pangalawa|ikatlo)(?:\s+option)?)[.!]?$/u', $words);
        $explicitStage = ! $prohibitMove && ! $feasible && ! $bulk && ! str_ends_with($words, '?')
            && ($explicitChoice || ($intent === 'move' && ($timeOnly || preg_match($direct, $words))))
            && ! preg_match('/[;]|\b(?:hindi|unless|if|preview|simulate|not|and|or|then|tapos|pati|tsaka)\b/u', $words);
        $operation = $intent;
        if ($clarify !== null) {
            $intent = 'clarify';
        }

        return compact('intent', 'operation', 'language', 'preference', 'day', 'start', 'section', 'code', 'excludeCodes', 'component', 'labGroup', 'room',
            'period', 'prohibitMove', 'bulk', 'sameTime', 'sameRoom', 'oneDay', 'datePhrase', 'ordinal', 'clarify', 'asTyped',
            'part', 'explicitStage', 'confirmSlot', 'fixedRoom', 'fixedTime');
    }

    private function preference(string $s): ?string
    {
        if (preg_match('/\b(english|filipino|tagalog|taglish)\s*(?:please|pls|lang|na lang)|\b(?:in|sa|using|use|speak|mag|mag-)\s*(english|filipino|tagalog|taglish)\b/u', $s, $m)) {
            return match (($m[1] ?? '') ?: $m[2]) {
                'english' => 'en', 'taglish' => 'mix', default => 'fil',
            };
        }

        return null;
    }

    private function detectLanguage(string $words): string
    {
        $filipino = preg_match('/\b(ang|ng|sa|na|yung|iyong|ito|itong|mo|lang|pala|ilipat|lipat|paki[\p{L}-]*|huwag|wag|bukas|pangalawa|ikalawa|puwede|pwede|muna|nang|ay|lahat|maliban|pa|ako|ulit|natin|paki)\b/u', $words);
        if (! $filipino) {
            return 'en';
        }

        return preg_match('/\b(?:move|check|same|morning|free|schedule|class|lecture|lectures|lec|quiz|option|second|monday|tuesday|wednesday|thursday|friday|except)\b/u', $words) ? 'mix' : 'fil';
    }

    private function ordinal(string $words): ?int
    {
        // Restrict shorthand to an answer/choice, not "second year" or "first-year section".
        if (preg_match('/^(?:(?:the|yung|ang|use|choose|select|take|pick|gamitin|piliin|i-pick|iyon|kunin)\s+)*(first|second|third|una|unang|pangalawa|ikalawa|ikatlo|pangatlo)\b(?![- ]year)/u', $words, $m)) {
            return match ($m[1]) {
                'first','una','unang' => 1, 'second','pangalawa','ikalawa' => 2, default => 3,
            };
        }
        if (preg_match('/^(?:(?:please|use|take|apply|place|put|pick|choose|select|the|yung|ang|gamitin|piliin)\s+)*(?:option|opsyon|choice)\s*#?(\d+)\b/u', $words, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function clock(string $words): array
    {
        $words = preg_replace('/(?<=\d)(?=[ap]\.?m\b)/u', ' ', $words);
        if (preg_match_all('/\b\d{1,2}(?::\d{2})?\s*[ap]\.?m\b|\b\d{1,2}:\d{2}\b/u', $words, $times, PREG_OFFSET_CAPTURE) > 1) {
            if (! preg_match('/\b(actually|instead|rather|pala|i mean)\b/u', $words)) {
                return [null, 'time'];
            }
            [, $offset] = end($times[0]);
            $words = substr($words, $offset);
        }
        $meridiem = null;
        if (preg_match('/\b(?:a\.?m\.?|umaga|morning)\b/u', $words)) {
            $meridiem = 'am';
        } elseif (preg_match('/\b(?:p\.?m\.?|hapon|gabi|afternoon|evening)\b/u', $words)) {
            $meridiem = 'pm';
        }

        if (preg_match('/\b(?:alas?|ala)[-\s]+([\p{L}]+)(?:\s+(?:y|at)\s+(medya|kalahati))?\b/u', $words, $m) && isset(self::HOURS[$m[1]])) {
            $hour = self::HOURS[$m[1]];
            $minute = isset($m[2]) ? 30 : 0;
        } elseif (preg_match('/\b(\d{1,2}):(\d{2})\b|\b(\d{1,2})\s*(?:[ap]\.?m\.?)\b/u', $words, $m)) {
            $hour = (int) (($m[1] ?? '') !== '' ? $m[1] : $m[3]);
            $minute = (int) ($m[2] ?? 0);
        } elseif (preg_match('/\b(?:at|alas|ala)[\s-]+(\d{1,2})\b/u', $words, $m)) {
            $hour = (int) $m[1];
            $minute = 0;
        } elseif (preg_match('/\balas?[-\s]+/u', $words)) {
            return [null, 'time'];
        } else {
            return [null, null];
        }
        if ($minute > 59 || $hour > 23 || ($meridiem !== null && ($hour < 1 || $hour > 12))) {
            return [null, 'time'];
        }
        if ($meridiem === null && $hour > 0 && $hour <= 12) {
            return [null, 'meridiem'];
        }
        if ($meridiem !== null) {
            $hour = $hour % 12 + ($meridiem === 'pm' ? 12 : 0);
        }

        return [$hour + $minute / 60, null];
    }

    private function references(string $original): array
    {
        $pieces = preg_split('/\b(?:except(?: for)?|excluding|maliban sa|bukod sa)\s+/iu', $original, 2);
        $body = $pieces[0];
        // "Friday 10:30" contains a weekday and an hour, not a subject code.
        $body = preg_replace('/\b(?:'.implode('|', self::WEEK).')\b/iu', ',', $body);
        $body = preg_replace('/\b\d{1,2}:\d{2}(?:\s*[ap]\.?m\.?)?|\b\d{1,2}\s*[ap]\.?m\b/iu', ',', $body);
        $section = null;
        if (preg_match('/\b((?:BS[A-Z0-9-]+|AB[A-Z0-9-]+|TM|BAELS|BTVT[A-Z0-9-]+)\s*[1-6][A-Z]{1,2})\b/iu', $body, $m)) {
            $section = strtoupper(trim($m[1]));
            $body = str_ireplace($m[0], ' ', $body);
        }
        $codePattern = '/\b([a-z]{2,9})\s*(\d{1,3}[a-z]?)\b/iu';
        $codes = function (string $text) use ($codePattern): array {
            preg_match_all($codePattern, $text, $matches, PREG_SET_ORDER);
            $codes = [];
            foreach ($matches as [$asTyped, $prefix, $suffix]) {
                if (! in_array(strtolower($prefix), ['room', 'at', 'sa', 'ng', 'nang', 'ala', 'alas', 'on', 'by', 'option', 'opsyon', 'for', 'the', 'and', 'to', 'from', 'around'], true)) {
                    $codes[strtoupper($prefix.' '.$suffix)] ??= $asTyped;
                }
            }

            return $codes;
        };

        $requested = $codes($body);
        $first = array_key_first($requested);

        return [$first, $section, array_keys($codes($pieces[1] ?? '')), $first !== null ? $requested[$first] : null];
    }
}
