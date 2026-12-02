<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\PlacementConflicts;
use App\Scheduling\TransferData;
use App\Scheduling\TransferFiles;
use Illuminate\Validation\ValidationException;

class TextIntake
{
    public const VERSION = 'table-text-1';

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
        $tables = $lines = [];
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
                $record = $this->record($raw);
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
        if ($count > self::MAX_ROWS || strlen(json_encode($tables, JSON_THROW_ON_ERROR)) > 1_000_000) {
            return ['kind' => 'txt', 'rowCount' => 0, 'message' => 'Split the notes into files with at most 500 timetable lines.'];
        }

        return ['kind' => 'txt', 'rowCount' => $count, 'lines' => $lines]
            + (count($tables) === 1 ? ['dataset' => array_key_first($tables), 'table' => reset($tables)] : ['tables' => $tables])
            + ($count === 0 ? ['message' => 'No timetable rows found. The note remains available in this chat.'] : []);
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
