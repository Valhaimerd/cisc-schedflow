<?php

namespace App\Scheduling;

use Illuminate\Support\Arr;

/** Editable workbook schema. Each projection is also the import comparison baseline. */
class TransferData
{
    public const VERSION = '1';

    public const COLUMNS = [
        'programs' => ['code', 'name'],
        'sections' => ['id', 'program_code', 'year', 'letter', 'students'],
        'subjects' => ['id', 'code', 'name', 'units', 'has_lab'],
        'class_cards' => ['id', 'subject_code', 'section', 'instructor', 'part_minutes', 'venue', 'lecture_id', 'group'],
        'class_placements' => ['id', 'card_id', 'part', 'room_id', 'weekday', 'start_time'],
        'assessment_cards' => ['id', 'source_card_id', 'subject_code', 'section', 'instructor', 'assessment_type', 'title', 'part_minutes', 'proctor', 'venue'],
        'assessment_placements' => ['id', 'card_id', 'part', 'room_id', 'weekday', 'start_time', 'date'],
    ];

    public static function displayTime(float $hour): string
    {
        $minutes = (int) round($hour * 60);

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function id(string $dataset, array $row): string
    {
        if ($dataset === 'programs') {
            return strtoupper($row['code'] ?? '');
        }
        if ($dataset === 'sections') {
            return strtolower($row['id'] ?: ($row['program_code'].$row['year'].$row['letter']));
        }

        return $row['id'] ?? '';
    }

    public static function naturalKey(string $dataset, array $row): string
    {
        $parts = match ($dataset) {
            'programs' => [$row['code']],
            'sections' => [$row['program_code'], $row['year'], $row['letter']],
            'subjects' => [$row['code']],
            'class_cards' => [$row['subject_code'], $row['section'], $row['lecture_id'], $row['group']],
            'assessment_cards' => $row['source_card_id'] !== '' && $row['subject_code'] === '' && $row['section'] === ''
                ? ['source', $row['source_card_id'], $row['assessment_type']]
                : [$row['subject_code'], $row['section'], $row['assessment_type']],
            default => [$row['card_id'], $row['part'] ?: '0'],
        };

        return implode('|', array_map(fn ($v) => preg_replace('/\s+/u', '', ClassCatalog::key($v)), $parts));
    }

    public static function externalSubject(array $subject): bool
    {
        return empty($subject['parentSubjectId']) && (! empty($subject['external']) || ! empty($subject['custom']));
    }

    public static function rows(array $state, array $catalog): array
    {
        $tables = array_fill_keys(array_keys(self::COLUMNS), []);
        foreach ($state['setup']['programs'] as $program) {
            $tables['programs'][$program['code']] = Arr::only($program, ['code', 'name']);
        }
        foreach ($catalog['sections'] as $section) {
            $tables['sections'][$section['id']] = [
                'id' => $section['id'], 'program_code' => $section['programs'][0], 'year' => (string) $section['year'],
                'letter' => strtoupper(substr($section['id'], -1)), 'students' => (string) ($section['students'] ?? ''),
            ];
        }
        $subjects = array_column($catalog['references'], null, 'id');
        foreach (array_filter($subjects, self::externalSubject(...)) as $subject) {
            $tables['subjects'][$subject['id']] = ['id' => $subject['id'], 'code' => $subject['code'], 'name' => $subject['name'],
                'units' => (string) $subject['units'], 'has_lab' => empty($subject['labComponentId']) ? 'no' : 'yes'];
        }
        foreach ($state['cards'] as $card) {
            $exam = $card['mode'] === 'exam';
            $definition = $subjects[$card['componentId'] ?? $card['subjectId'] ?? ''] ?? null;
            $row = ['id' => $card['id'], 'subject_code' => $definition['code'] ?? ($card['label'] ?: $card['subject']),
                'section' => $card['lab']['baseSection'] ?? $card['section'], 'instructor' => $card['instructor'] ?? '',
                'part_minutes' => implode('|', $card['parts']), 'venue' => $card[$exam ? 'examVenue' : 'externalVenue']['name'] ?? $card['roomId'] ?? ''];
            if ($exam) {
                $source = AssessmentCatalog::source($card, $state['cards'], $state['entries'], $catalog['instructors']);
                $row += ['source_card_id' => $source['id'] ?? '', 'assessment_type' => $card['assessmentType'] ?? '',
                    'title' => $card['subject'], 'proctor' => $card['proctor'] ?? ''];
            } else {
                $row += ['lecture_id' => $card['lab']['lectureId'] ?? '', 'group' => $card['lab']['groupId'] ?? ''];
            }
            $tables[$exam ? 'assessment_cards' : 'class_cards'][$card['id']] = $row;
        }
        foreach ($state['entries'] as $entry) {
            $exam = $entry['mode'] === 'exam';
            $row = ['id' => $entry['id'], 'card_id' => $entry['cardId'], 'part' => (string) $entry['part'], 'room_id' => $entry['roomId'],
                'weekday' => (string) ($entry['day'] + 1), 'start_time' => self::displayTime($entry['start'])];
            if ($exam) {
                $row['date'] = $entry['date'] ?? '';
                $weekday = PlacementConflicts::weekdayForDate($row['date']);
                if ($weekday !== null) {
                    $row['weekday'] = (string) ($weekday + 1);
                }
            }
            $tables[$exam ? 'assessment_placements' : 'class_placements'][$entry['id']] = $row;
        }

        return $tables;
    }

    public static function tables(object $term, array $datasets, array $rows, bool $template, bool $workbook, ?string $sourceContext = null): array
    {
        $tables = [];
        $metadata = ['schema_version' => self::VERSION, 'term_id' => $term->id, 'source_revision' => (string) $term->revision];
        if ($sourceContext !== null) {
            $metadata['source_context'] = $sourceContext;
        }
        if ($workbook) {
            $tables['metadata'] = ['columns' => array_keys($metadata), 'rows' => [$metadata]];
            if ($template) {
                $guides = [
                    'programs' => ['code, name', 'DEMO, Example partner program'],
                    'sections' => ['program_code, year (1–4), letter (A–H)', 'DEMO, 1, A. Leave students blank for an unknown count.'],
                    'subjects' => ['code, name, units', 'DEMO 10, Example subject, 3. Use yes or no for has_lab.'],
                    'class_cards' => ['subject_code, section', 'DEMO 10, DEMO 1A. Supply a stable id such as demo-lecture for use on other sheets. Blank venue uses CISC rooms.'],
                    'class_placements' => ['card_id, room_id, weekday (Monday=1), start_time (HH:mm)', 'demo-lecture, g3, 1, 09:00. Part 0 is the first meeting.'],
                    'assessment_cards' => ['source_card_id, assessment_type', 'demo-lecture, Quiz. The complete class must be placed and have an active instructor.'],
                    'assessment_placements' => ['card_id, room_id, weekday, start_time, date (YYYY-MM-DD)', 'Use the assessment card ID, a room ID, and a date inside the selected semester.'],
                ];
                $guide = [];
                foreach ($datasets as $dataset) {
                    [$fields, $example] = $guides[$dataset];
                    $guide[] = ['sheet' => $dataset, 'required_for_new_rows' => $fields, 'example_and_notes' => $example];
                }
                $tables['instructions'] = ['columns' => ['sheet', 'required_for_new_rows', 'example_and_notes'], 'rows' => $guide];
            }
        }
        foreach ($datasets as $dataset) {
            $columns = self::COLUMNS[$dataset];
            $records = $template ? [] : array_values($rows[$dataset] ?? []);
            if (! $workbook) {
                $columns = [...$columns, ...array_keys($metadata)];
                $records = array_map(fn ($r) => $r + $metadata, $records);
            }
            $tables[$dataset] = ['columns' => $columns, 'rows' => $records];
        }

        return $tables;
    }

    public static function read(object $term, array $tables, array $datasets, array $mapping, array $edits): array
    {
        $rows = $sheets = $warnings = [];
        $datasets = array_flip($datasets);
        $bookRevision = null;
        foreach ($tables as $name => $table) {
            if (self::heading($name) !== 'metadata') {
                continue;
            }
            foreach ($table['rows'] as $metadata) {
                self::checkMetadata($term, $metadata);
                if (($metadata['source_revision'] ?? '') !== '') {
                    $bookRevision = (string) $metadata['source_revision'];
                }
            }
        }
        foreach ($tables as $name => $table) {
            $dataset = self::heading($name);
            if (in_array($dataset, ['metadata', 'instructions'], true)) {
                continue;
            }
            $sheets[] = ['name' => $dataset, 'count' => count($table['rows'])];
            if (! isset(self::COLUMNS[$dataset])) {
                $warnings[] = "Unrecognized sheet $name. Its rows will be skipped.";

                continue;
            }
            if ($datasets && ! isset($datasets[$dataset])) {
                continue;
            }
            $columns = array_flip(self::COLUMNS[$dataset]);
            $headings = [];
            foreach ($table['columns'] as $original) {
                $field = $mapping[$dataset][$original] ?? self::heading($original);
                if ($field === '') {
                    continue;
                }
                abort_if(isset($headings[$field]), 422, "Two columns in $name map to $field.");
                $headings[$field] = $original;
                if (! isset($columns[$field]) && ! in_array($field, ['term_id', 'schema_version', 'source_revision', 'source_context', 'location', 'subject', 'section', 'uid', 'recurrence', 'excluded_dates', 'end_time', 'date', 'series_start', 'series_until', 'duration_minutes'], true)
                    && ! (isset($table['evidence']) && in_array($field, ['subject_code', 'assessment_type'], true))) {
                    $warnings[] = "Unmapped column $original in $name.";
                }
            }
            foreach ($table['rows'] as $i => $source) {
                $fields = [];
                foreach ($headings as $field => $original) {
                    $fields[$field] = trim((string) ($source[$original] ?? ''));
                }
                self::checkMetadata($term, $fields);
                $coord = $table['sources'][$i] ?? $i + 2;
                $key = "$dataset:$coord";
                // Multiple events may share a UID. File order disambiguates review rows only.
                if (isset($rows[$key])) {
                    $key .= '#'.($i + 1);
                }
                $evidence = $table['evidence'][$i] ?? null;
                $fields = array_replace($fields, array_map(fn ($value) => trim((string) $value), Arr::only($edits[$key] ?? [], self::COLUMNS[$dataset])));
                $values = array_replace(array_fill_keys(self::COLUMNS[$dataset], ''), Arr::only($fields, self::COLUMNS[$dataset]));
                $revision = $fields['source_revision'] ?? $bookRevision;
                $older = $revision !== null && $revision !== '' && (int) $revision !== (int) $term->revision;
                if ($older) {
                    $warnings[] = "File revision $revision differs from saved revision {$term->revision}. Review each difference.";
                }
                if (empty($values['room_id']) && isset($fields['location']) && str_ends_with($dataset, 'placements')) {
                    $values['room_id'] = $fields['location'];
                }
                $rows[$key] = ['key' => $key, 'dataset' => $dataset, 'row' => $coord, 'values' => $values,
                    'calendar' => Arr::only($fields, ['uid', 'end_time', 'series_start', 'series_until', 'excluded_dates', 'duration_minutes']),
                    'issue' => $table['issues'][$i] ?? null, 'older' => $older];
                if ($evidence !== null) {
                    $rows[$key]['evidence'] = $evidence;
                    $rows[$key]['anchors'] = Arr::only($fields, ['subject_code', 'section', 'assessment_type']);
                }
            }
        }

        return ['input' => array_values($rows), 'sheets' => $sheets, 'warnings' => array_values(array_unique($warnings))];
    }

    private static function heading(string $value): string
    {
        return strtolower(str_replace([' ', '-'], '_', trim($value)));
    }

    private static function checkMetadata(object $term, array $metadata): void
    {
        abort_if(! empty($metadata['term_id']) && $metadata['term_id'] !== $term->id, 422, 'This file belongs to a different academic term.');
        abort_if(! empty($metadata['schema_version']) && (string) $metadata['schema_version'] !== self::VERSION, 422, 'Choose a supported SchedFlow template version.');
        abort_if(($metadata['source_revision'] ?? '') !== '' && ! ctype_digit((string) $metadata['source_revision']), 422, 'Choose a valid source revision.');
    }
}
