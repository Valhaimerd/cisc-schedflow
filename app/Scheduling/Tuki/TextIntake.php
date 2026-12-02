<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\PlacementConflicts;
use App\Scheduling\TransferData;
use App\Scheduling\TransferFiles;
use Illuminate\Validation\ValidationException;

class TextIntake
{
    public const VERSION = 'table-text-2';

    private const MAX_ROWS = 500;

    private const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(private TransferFiles $files) {}

    public function csv(string $path): array
    {
        try {
            $table = $this->files->intakeCsv($path);
        } catch (ValidationException $exception) {
            return ['kind' => 'csv', 'rowCount' => 0, 'message' => $exception->validator->errors()->first()];
        }
        if (count($table['rows']) > self::MAX_ROWS || strlen(json_encode($table, JSON_THROW_ON_ERROR)) > 750_000) {
            return ['kind' => 'csv', 'rowCount' => 0, 'message' => 'Split this CSV into smaller files for chat, or import it directly in Import / Export.'];
        }
        $columns = array_combine($table['columns'], array_map(TransferFiles::columnLetter(...), array_keys($table['columns'])));
        $table['evidence'] = [];
        foreach ($table['rows'] as $i => $row) {
            $table['evidence'][] = ['kind' => 'csv', 'row' => $table['sources'][$i], 'cells' => array_intersect_key($columns, $row), 'raw' => $row];
        }
        $dataset = $this->dataset($table['columns']);

        return ['kind' => 'csv', 'dataset' => $dataset, 'rowCount' => count($table['rows']), 'table' => $table,
            'message' => $dataset ? null : 'Choose a dataset and confirm the column mapping.'];
    }

    public function text(string $path): array
    {
        $tables = $lines = $details = [];
        $lineCount = 0;
        $stream = fopen($path, 'rb');
        try {
            while (($line = fgets($stream, 4098)) !== false) {
                if (++$lineCount > 2000 || strlen($line) > 4096) {
                    return ['kind' => 'txt', 'rowCount' => 0, 'message' => 'Split this text into files with at most 2,000 lines and 4 KiB per line.'];
                }
                $raw = trim($lineCount === 1 ? preg_replace('/^\xEF\xBB\xBF/', '', $line) : $line);
                if ($raw === '') {
                    continue;
                }
                if (count($lines) < 60) {
                    $lines[] = ['line' => $lineCount, 'raw' => mb_strimwidth($raw, 0, 220, '…')];
                }
                if (preg_match('/^(?<code>[A-Z]{2,12}\s*\d+[A-Z]?)\s+is\s+(?<title>.+?)\.\s*(?<section>[A-Z][A-Z0-9-]+\s+[1-4][A-H])\s+takes\s+(?:one|a|an)\s+(?<minutes>\d+)-minute\s+lecture\s+with\s+(?<teacher>[^.|]+)\.?$/iuD', $raw, $m)) {
                    $details[] = ['subject_code' => $m['code'], 'title' => trim($m['title']), 'section' => $m['section'], 'instructor' => trim($m['teacher']),
                        'duration_minutes' => $m['minutes'], 'evidence' => ['kind' => 'txt', 'line' => $lineCount, 'raw' => $raw]];

                    continue;
                }
                $record = $this->record($raw);
                if ($record === null && preg_match('/^(?<teacher>[\pL .’\'-]+?)\s+(?:teaches|handles)\s+(?<subject>[^|.]+?)\s+(?:to|for)\s+(?<section>[A-Z][A-Z0-9-]+\s+[1-4][A-H])\s+on\s+(?<day>Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)s?[,\s]+(?<start>[\w :]+?)\s*(?:to|-)\s*(?<end>[\w :]+?)\s+(?:in|at)\s+(?<room>[^|.]+)\.?$/iuD', $raw, $m)) {
                    $end = $this->clock($m['end']);
                    $start = $this->clock($m['start'], beforeNoon: $end === '12:00');
                    $record = ['subject_code' => trim($m['subject']), 'section' => trim($m['section']),
                        'weekday' => (string) (array_search(ucfirst(strtolower($m['day'])), self::DAYS, true) + 1),
                        'start_time' => $start ?? '', 'duration_minutes' => '', 'room_id' => trim($m['room'])];
                    if ($start && $end && $end > $start) {
                        $record['duration_minutes'] = (string) ((strtotime($end) - strtotime($start)) / 60);
                    }
                    $details[] = ['subject_code' => $record['subject_code'], 'section' => $record['section'], 'instructor' => trim($m['teacher']),
                        'evidence' => ['kind' => 'txt', 'line' => $lineCount, 'raw' => $raw]];
                }
                if ($record === null) {
                    continue;
                }
                $dataset = empty($record['date']) ? 'class_placements' : 'assessment_placements';
                $table = $tables[$dataset] ?? ['columns' => array_keys($record), 'rows' => [], 'sources' => [], 'evidence' => [], 'issues' => []];
                $table['rows'][] = $record;
                $table['sources'][] = $lineCount;
                $table['evidence'][] = ['kind' => 'txt', 'line' => $lineCount, 'raw' => $raw];
                $tables[$dataset] = $table;
            }
        } finally {
            fclose($stream);
        }
        $count = array_sum(array_map(fn (array $table) => count($table['rows']), $tables));
        if ($count > self::MAX_ROWS || count($details) > self::MAX_ROWS || strlen(json_encode([$tables, $details], JSON_THROW_ON_ERROR)) > 1_000_000) {
            return ['kind' => 'txt', 'rowCount' => 0, 'message' => 'Split the notes into files with at most 500 timetable lines.'];
        }

        return ['kind' => 'txt', 'rowCount' => $count, 'lines' => $lines, 'cardDetails' => $details]
            + (count($tables) === 1 ? ['dataset' => array_key_first($tables), 'table' => reset($tables)] : ['tables' => $tables])
            + ($count === 0 ? ['message' => $details ? 'Class details found without meeting times.' : 'No timetable rows found. The note remains available in this chat.'] : []);
    }

    private function clock(string $value, bool $beforeNoon = false): ?string
    {
        $value = strtolower(trim($value));
        if ($value === 'noon') {
            return '12:00';
        }
        $hours = ['one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve'];
        $value = preg_replace_callback('/^('.implode('|', $hours).')\b/', fn ($m) => (string) (array_search($m[1], $hours, true) + 1), $value);
        if (! preg_match('/^(\d{1,2})(?::(00|30))?\s*(am|pm)?$/D', $value, $m)) {
            return null;
        }
        $hour = (int) $m[1];
        if (! empty($m[3])) {
            if ($hour < 1 || $hour > 12) {
                return null;
            }
            $hour = $hour % 12 + ($m[3] === 'pm' ? 12 : 0);
        } elseif ($hour < 12 && ! $beforeNoon && ! str_starts_with($value, '0')) {
            return null;
        }

        return $hour < 7 || $hour > 19 ? null : sprintf('%02d:%02d', $hour, (int) ($m[2] ?? 0));
    }

    private function record(string $line): ?array
    {
        $parts = array_map('trim', explode('|', preg_replace('/^\d+[.)]\s+/', '', $line)));
        if (! in_array(count($parts), [4, 5], true)
            || ! preg_match('/^[A-Z]{2,12}\s*\d+[A-Z0-9-]*$/iD', $parts[0])
            || ! preg_match('/^[A-Z][A-Z0-9-]{1,20}\s+[1-4][A-H]x?$/iD', $parts[1])
            || ! preg_match('/^(\d{1,2}):(00|30)\s*[-–—]\s*(\d{1,2}):(00|30)$/uD', $parts[3], $time)) {
            return null;
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $parts[2]) ? $parts[2] : null;
        if ($date !== null) {
            $day = PlacementConflicts::weekdayForDate($date);
        } else {
            $day = array_search(strtolower($parts[2]), array_map('strtolower', self::DAYS), true);
            if ($day === false) {
                $day = array_search(strtolower($parts[2]), array_map(fn ($name) => strtolower(substr($name, 0, 3)), self::DAYS), true);
            }
        }
        $start = 60 * (int) $time[1] + (int) $time[2];
        $end = 60 * (int) $time[3] + (int) $time[4];
        if ($day === null || $day === false || $start < 420 || $end > 1140 || $end <= $start) {
            return null;
        }

        return ['subject_code' => $parts[0], 'section' => $parts[1], 'weekday' => (string) ($day + 1),
            'start_time' => TransferData::displayTime($start / 60), 'duration_minutes' => (string) ($end - $start), 'room_id' => $parts[4] ?? '']
            + ($date ? ['date' => $date] : []);
    }

    private function dataset(array $columns): ?string
    {
        $names = array_fill_keys(array_map(fn (string $value) => strtolower(str_replace([' ', '-'], '_', trim($value))), $columns), true);
        $matches = [];
        foreach ([
            'assessment_placements' => ['start_time', 'date'],
            'class_placements' => ['start_time', 'weekday'],
            'assessment_cards' => ['assessment_type'],
            'class_cards' => ['subject_code', 'section'],
            'subjects' => ['code', 'name', 'units'],
            'sections' => ['program_code', 'year'],
            'programs' => ['code', 'name'],
        ] as $dataset => $required) {
            if (! array_diff_key(array_flip($required), $names)) {
                $matches[] = $dataset;
            }
        }

        return $matches[0] ?? null;
    }
}
