<?php

namespace App\Scheduling;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Resolve source rows against stable keys before changing any draft data. */
class TransferDataRows
{
    public static function classify(array $input, array $existing, string $term): array
    {
        $natural = $seen = $result = [];
        foreach ($existing as $dataset => $records) {
            foreach ($records as $id => $record) {
                $natural[$dataset][TransferData::naturalKey($dataset, $record)][] = $id;
                if ($dataset === 'assessment_cards' && $record['source_card_id'] !== '') {
                    $alias = array_replace($record, ['subject_code' => '', 'section' => '']);
                    $natural[$dataset][TransferData::naturalKey($dataset, $alias)][] = $id;
                }
            }
        }
        foreach ($input as $item) {
            $dataset = $item['dataset'];
            $v = $item['values'];
            $key = $item['key'];
            $before = [];
            $status = 'ready';
            $message = '';
            try {
                abort_if(! empty($item['issue']), 422, $item['issue'] ?? '');
                if (isset($item['evidence']) && str_ends_with($dataset, '_placements')) {
                    $required = ['room_id', 'weekday', 'start_time'];
                    if ($dataset === 'assessment_placements') {
                        $required[] = 'date';
                    }
                    foreach ($required as $field) {
                        abort_if($v[$field] === '', 422, "Confirm $field from the source before applying this row.");
                    }
                }
                self::normalize($dataset, $v);
                $id = TransferData::id($dataset, $v);
                if ($id !== '' && isset($existing[$dataset][$id])) {
                    $before = $existing[$dataset][$id];
                } else {
                    $matches = $natural[$dataset][TransferData::naturalKey($dataset, $v)] ?? [];
                    abort_if(count($matches) > 1, 422, 'Several records match. Choose a stable ID.');
                    if ($matches) {
                        abort_if($id !== '' && $id !== $matches[0] && ! ($dataset === 'programs' && strcasecmp($id, $matches[0]) === 0), 422, 'The supplied ID and the matching record disagree. Use the existing ID.');
                        $id = $matches[0];
                        $before = $existing[$dataset][$id];
                    }
                }
                if (! $id) {
                    $hash = substr(hash('sha256', $term.'|'.$dataset.'|'.TransferData::naturalKey($dataset, $v)), 0, 32);
                    $id = $dataset === 'subjects' ? 'custom-subject:'.$hash : 'transfer-'.$hash;
                }
                if ($dataset !== 'programs') {
                    $v['id'] = $id;
                } elseif ($before) {
                    $v['code'] = $before['code'];
                }
                if ($dataset === 'sections' && $before && strcasecmp($v['program_code'], $before['program_code']) === 0) {
                    $v['program_code'] = $before['program_code'];
                }
                foreach ($v as $field => &$value) {
                    if ($value === '') {
                        $value = $before[$field] ?? '';
                    } elseif ($value === '[clear]') {
                        abort_unless(in_array($field, ['students', 'proctor', 'venue'], true), 422, "$field cannot be cleared this way.");
                        $value = '';
                    }
                }
                unset($value);
                $recordKey = $dataset.':'.$id;
                if (isset($seen[$recordKey])) {
                    $result[$seen[$recordKey]]['status'] = 'blocked';
                    $result[$seen[$recordKey]]['message'] = 'This record occurs more than once in the file.';
                    abort(422, 'This record occurs more than once in the file.');
                }
                $seen[$recordKey] = $key;
                $status = $before ? ($before == $v ? 'unchanged' : 'update') : 'ready';
                if ($status === 'update') {
                    $message = 'Review changed fields and choose whether to update this record.';
                }
                if ($status === 'ready' && ! empty($item['older'])) {
                    $status = 'update';
                    $message = 'This record is absent from the current draft. Approve its addition from the older file.';
                }
                if ($status === 'unchanged') {
                    $message = 'Already present.';
                }
            } catch (HttpExceptionInterface|ValidationException $error) {
                $status = 'blocked';
                $message = $error->getMessage();
            }
            $result[$key] = ['key' => $key, 'dataset' => $dataset, 'row' => $item['row'], 'status' => $status, 'message' => $message,
                'label' => self::label($dataset, $v), 'before' => $before, 'after' => $v, 'calendar' => $item['calendar'] ?? []]
                + (isset($item['evidence']) ? ['evidence' => $item['evidence']] : []);
        }

        return $result;
    }

    private static function label(string $dataset, array $row): string
    {
        return match ($dataset) {
            'subjects','programs' => trim(($row['code'] ?? '').' '.($row['name'] ?? '')),
            'sections' => ($row['program_code'] ?? '').' '.($row['year'] ?? '').($row['letter'] ?? ''),
            'class_cards','assessment_cards' => trim(($row['subject_code'] ?? '').' · '.($row['section'] ?? '')),
            default => trim(($row['card_id'] ?: ($row['id'] ?? '')).' · '.($row['start_time'] ?? '')),
        };
    }

    private static function normalize(string $dataset, array &$row): void
    {
        if ($dataset === 'programs') {
            $row['code'] = strtoupper($row['code']);
        }
        if ($dataset === 'sections') {
            $row['id'] = strtolower($row['id']);
            $row['program_code'] = strtoupper($row['program_code']);
            $row['letter'] = strtoupper($row['letter']);
        }
        if ($dataset === 'subjects' && $row['has_lab'] !== '') {
            $lab = filter_var($row['has_lab'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            abort_if($lab === null, 422, 'Use yes or no for has_lab.');
            $row['has_lab'] = $lab ? 'yes' : 'no';
        }
        if (str_ends_with($dataset, 'placements')) {
            if ($row['weekday'] !== '' && ! ctype_digit($row['weekday'])) {
                $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
                $day = strtolower($row['weekday']);
                $weekday = array_search($day, $days, true);
                if ($weekday === false) {
                    $weekday = array_search($day, array_map(fn ($d) => substr($d, 0, 3), $days), true);
                }
                abort_if($weekday === false, 422, 'Use Monday through Sunday or weekday 1–7.');
                $row['weekday'] = (string) ($weekday + 1);
            }
            if ($row['start_time'] !== '' && preg_match('/^(\d{1,2}):(\d{2})(?::00)?$/D', $row['start_time'], $time)) {
                $row['start_time'] = sprintf('%02d:%02d', (int) $time[1], (int) $time[2]);
            }
        }
    }
}
