<?php

namespace App\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\Reader;
use Sabre\VObject\TimeZoneUtil;

final class TransferCalendar
{
    private const DAYS = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

    private const COLUMNS = [
        'id', 'card_id', 'part', 'room_id', 'weekday', 'start_time', 'date', 'end_time',
        'uid', 'location', 'subject', 'section', 'recurrence', 'series_start', 'series_until', 'excluded_dates', 'term_id',
    ];

    private readonly DateTimeZone $campus;

    private readonly DateTimeZone $utc;

    public function __construct()
    {
        $this->campus = new DateTimeZone('Asia/Manila');
        $this->utc = new DateTimeZone('UTC');
    }

    public function write(array $entries, string $startsOn, string $endsOn, array $nonTeachingDates, array $suspensions, string $termId, ?string $reviewLabel = null, ?string $reviewVersion = null): string
    {
        $first = new DateTimeImmutable($startsOn, $this->campus);
        $last = new DateTimeImmutable($endsOn, $this->campus);
        $calendar = new VCalendar(['PRODID' => '-//SchedFlow//Campus Timetables//EN', 'CALSCALE' => 'GREGORIAN']);
        if ($reviewLabel !== null) {
            $calendar->add('X-WR-CALNAME', $reviewLabel);
        }
        $uidScope = $reviewVersion === null ? $termId : $termId."\0".$reviewVersion;
        foreach ($entries as $entry) {
            $recurring = $entry['mode'] === 'schedule';
            $day = (int) $entry['day'];
            $offset = ($day + 1 - (int) $first->format('N') + 7) % 7;
            $date = $recurring ? $first->modify("+$offset days") : new DateTimeImmutable($entry['date'], $this->campus);
            if ($date < $first || $date > $last) {
                continue;
            }
            $start = $this->atHour($date, (float) $entry['start']);
            $end = $this->atHour($date, (float) $entry['end']);
            $description = array_filter([$reviewLabel, $entry['section'] ?? '', $entry['instructor'] ?? '', $entry['proctor'] ?? '']);
            $event = $calendar->add('VEVENT', [
                'UID' => hash('sha256', $uidScope."\0".$entry['id']).'@schedflow',
                'DTSTART' => $start->setTimezone($this->utc),
                'DTEND' => $end->setTimezone($this->utc),
                'SUMMARY' => $entry['subject'],
                'DESCRIPTION' => implode(' · ', array_unique($description)),
                'LOCATION' => $entry['roomLabel'] ?? $entry['roomId'],
            ]);
            $metadata = ['PLACEMENT-ID' => $entry['id'], 'SECTION' => $entry['section'] ?? '',
                'ROOM-ID' => $entry['roomId'], 'CARD-ID' => $entry['cardId'] ?? '', 'TERM-ID' => $termId,
                'PART' => isset($entry['part']) ? (string) $entry['part'] : ''];
            foreach ($metadata as $name => $value) {
                if ($value !== '') {
                    $event->add('X-SCHEDFLOW-'.$name, $value, ['VALUE' => 'TEXT']);
                }
            }
            if ($recurring) {
                $until = $last->setTime(23, 59, 59)->setTimezone($this->utc)->format('Ymd\THis\Z');
                $event->add('RRULE', 'FREQ=WEEKLY;UNTIL='.$until);
                $excluded = $nonTeachingDates;
                foreach ($suspensions as $suspension) {
                    if (in_array($entry['id'], $suspension['placementIds'] ?? [], true)) {
                        $excluded[] = $suspension['date'];
                    }
                }
                $exceptions = [];
                foreach (array_unique($excluded) as $excludedOn) {
                    $exception = new DateTimeImmutable($excludedOn, $this->campus);
                    if ($exception >= $date && $exception <= $last && (int) $exception->format('N') === $day + 1) {
                        $exceptions[] = $this->atHour($exception, (float) $entry['start'])->setTimezone($this->utc);
                    }
                }
                if ($exceptions) {
                    $event->add('EXDATE', $exceptions);
                }
            }
        }

        return $calendar->serialize();
    }

    private function atHour(DateTimeImmutable $date, float $hour): DateTimeImmutable
    {
        $minutes = (int) round($hour * 60);

        return $date->setTime(intdiv($minutes, 60), $minutes % 60);
    }

    public function read(string $path): array
    {
        if (filesize($path) > 2 * 1024 * 1024) {
            $this->invalid('Choose an ICS file of up to 2 MiB.');
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($path));
        if (! mb_check_encoding($text, 'UTF-8') || ! str_starts_with(strtoupper(ltrim($text)), 'BEGIN:VCALENDAR')) {
            $this->invalid('Choose a UTF-8 iCalendar file containing a calendar.');
        }
        // Bound object construction before giving the document to the component parser.
        $lines = str_replace(["\r\n", "\r"], "\n", $text);
        if (substr_count($lines, "\n") > 35_000) {
            $this->invalid('The calendar is too large to review in one file.');
        }
        $depth = $components = 0;
        foreach (explode("\n", $lines) as $line) {
            if (strlen($line) > 32_768) {
                $this->invalid('The calendar is too large to review in one file.');
            }
            if (stripos($line, 'BEGIN:') === 0 && (++$depth > 8 || ++$components > 2000)) {
                $this->invalid('The calendar contains too many components.');
            }
            if (stripos($line, 'END:') === 0 && --$depth < 0) {
                $this->invalid('Check the calendar component boundaries.');
            }
        }
        if ($depth !== 0 || preg_match_all('/^BEGIN:VCALENDAR\s*$/im', $text) !== 1) {
            $this->invalid('Choose one complete iCalendar file.');
        }
        $calendar = Reader::read($text);
        if (! $calendar instanceof VCalendar || ! count($calendar->select('VEVENT'))) {
            $this->invalid('This calendar contains no events to review.');
        }

        $uids = [];
        foreach ($calendar->select('VEVENT') as $event) {
            $uid = (string) $event->UID;
            $uids[$uid] = ($uids[$uid] ?? 0) + 1;
        }
        $tables = [];
        foreach ($calendar->select('VEVENT') as $event) {
            $uid = (string) $event->UID;
            $class = isset($event->RRULE) || isset($event->{'RECURRENCE-ID'}) || isset($event->RDATE);
            $table = $class ? 'class_placements' : 'assessment_placements';
            $tables[$table] ??= ['columns' => self::COLUMNS, 'sources' => [], 'rows' => [], 'issues' => []];
            $row = array_replace(array_fill_keys(self::COLUMNS, ''), [
                'id' => (string) ($event->{'X-SCHEDFLOW-PLACEMENT-ID'} ?? $uid), 'uid' => $uid,
                'card_id' => (string) $event->{'X-SCHEDFLOW-CARD-ID'}, 'part' => (string) $event->{'X-SCHEDFLOW-PART'},
                'room_id' => (string) $event->{'X-SCHEDFLOW-ROOM-ID'}, 'term_id' => (string) $event->{'X-SCHEDFLOW-TERM-ID'},
                'section' => (string) $event->{'X-SCHEDFLOW-SECTION'}, 'location' => (string) $event->LOCATION,
                'subject' => (string) $event->SUMMARY, 'recurrence' => (string) $event->RRULE,
            ]);
            $issue = $this->readTimes($calendar, $event, $row, $class);
            if ($uid === '' || $uids[$uid] > 1 || isset($event->{'RECURRENCE-ID'}) || strtoupper((string) $event->STATUS) === 'CANCELLED'
                || strtoupper((string) $calendar->METHOD) === 'CANCEL') {
                $issue = 'Choose a single current event with a unique UID. Reconcile cancelled, duplicate or individually changed meetings first.';
            }
            $tables[$table]['sources'][] = $uid ?: 'Event '.(count($tables[$table]['rows']) + 1);
            $tables[$table]['rows'][] = $row;
            $tables[$table]['issues'][] = $issue;
        }

        return $tables;
    }

    private function readTimes(VCalendar $calendar, VEvent $event, array &$row, bool $class): ?string
    {
        try {
            if (! isset($event->DTSTART, $event->DTEND) || ! $event->DTSTART->hasTime() || ! $event->DTEND->hasTime()) {
                return 'Supply a dated start and end time for this meeting.';
            }
            foreach ([$event->DTSTART, $event->DTEND, ...$event->select('EXDATE')] as $property) {
                $tzid = (string) $property['TZID'];
                if ($tzid !== '') {
                    $zone = TimeZoneUtil::getTimeZone($tzid, $calendar, true);
                    if ($class && ! in_array($zone->getName(), ['UTC', 'Asia/Manila', 'Etc/UTC'], true)) {
                        return 'Review this weekly series in campus time or UTC before importing.';
                    }
                }
            }
            $start = $event->DTSTART->getDateTime($this->campus)->setTimezone($this->campus);
            $end = $event->DTEND->getDateTime($this->campus)->setTimezone($this->campus);
            $row['weekday'] = $start->format('N');
            $row['start_time'] = $start->format('H:i');
            $row['end_time'] = $end->format('H:i');
            if ($end <= $start || $start->format('Y-m-d') !== $end->format('Y-m-d') || $start->format('s') !== '00' || $end->format('s') !== '00') {
                return 'Supply a positive same-day meeting with whole-minute times.';
            }
            if (! $class) {
                $row['date'] = $start->format('Y-m-d');

                return isset($event->EXDATE) ? 'A dated assessment cannot have recurrence exclusions.' : null;
            }
            $row['series_start'] = $start->format('Y-m-d');
            if (! isset($event->RRULE) || count($event->select('RRULE')) !== 1 || isset($event->RDATE) || isset($event->EXRULE)) {
                return 'Choose a single weekly class recurrence.';
            }
            $parts = $event->RRULE->getParts();
            if (($parts['FREQ'] ?? '') !== 'WEEKLY' || (int) ($parts['INTERVAL'] ?? 1) !== 1
                || array_diff(array_keys($parts), ['FREQ', 'INTERVAL', 'WKST', 'BYDAY', 'UNTIL', 'COUNT'])
                || (isset($parts['BYDAY']) && (array) $parts['BYDAY'] !== [self::DAYS[(int) $row['weekday'] - 1]])) {
                return 'Only a weekly class on one weekday can use the recurring class grid.';
            }
            if (isset($parts['UNTIL']) && ! isset($parts['COUNT'])) {
                $until = DateTimeParser::parse($parts['UNTIL'], $this->campus)->setTimezone($this->campus);
                if ($until < $start || ((int) $until->format('N') === (int) $row['weekday'] && $until->format('H:i:s') < $start->format('H:i:s'))) {
                    return 'Review the exact last occurrence before importing this weekly series.';
                }
                $row['series_until'] = $until->format('Y-m-d');
            } elseif (isset($parts['COUNT']) && ! isset($parts['UNTIL']) && (int) $parts['COUNT'] >= 1 && (int) $parts['COUNT'] <= 53) {
                $row['series_until'] = $start->modify('+'.((int) $parts['COUNT'] - 1).' weeks')->format('Y-m-d');
            } else {
                return 'Use a weekly series with an explicit semester end or a bounded count.';
            }
            $exceptions = [];
            foreach ($event->select('EXDATE') as $property) {
                foreach ($property->getDateTimes($this->campus) as $exception) {
                    $local = $exception->setTimezone($this->campus);
                    if (! $property->hasTime() || $local->format('N H:i:s') !== $start->format('N H:i:s')) {
                        return 'Match each excluded date to an occurrence of this weekly class.';
                    }
                    $exceptions[] = $local->format('Y-m-d');
                }
            }
            $row['excluded_dates'] = implode(',', array_unique($exceptions));

            return null;
        } catch (\Exception|\ValueError $error) {
            return 'Check this event’s dates, time zone and recurrence before importing.';
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
