<?php

namespace App\Scheduling\Tuki;

class ProposalDiff
{
    public static function records(array $baseline, array $initial, array $current): array
    {
        $before = array_column($baseline, null, 'id');
        $tuki = array_column($initial, null, 'id');
        $after = array_column($current, null, 'id');
        $changes = [];
        foreach (array_keys($before + $tuki + $after) as $id) {
            $values = ['before' => $before[$id] ?? null, 'tuki' => $tuki[$id] ?? null, 'current' => $after[$id] ?? null];
            if ($values['before'] != $values['tuki'] || $values['before'] != $values['current']) {
                $changes[] = $values;
            }
        }

        return $changes;
    }

    public static function setup(array $baseline, array $initial, array $current): array
    {
        $before = self::setupRecords($baseline['setup']);
        $tuki = self::setupRecords($initial['setup']);
        $after = self::setupRecords($current['setup']);

        return array_map(function ($row) {
            $record = $row['current'] ?? $row['tuki'] ?? $row['before'];

            return ['id' => $record['id'], 'label' => $record['label']] + array_map(fn ($value) => $value['value'] ?? null, $row);
        }, self::records($before, $tuki, $after));
    }

    private static function setupRecords(array $setup): array
    {
        $records = [];
        $programs = [['code' => 'BSIT', 'name' => 'BS Information Technology', 'years' => $setup['counts']], ...$setup['programs']];
        foreach ($programs as $program) {
            $years = [];
            foreach ($program['years'] as $index => $count) {
                $year = $index + 1;
                if ($count > 0 || in_array($year, $program['enabledYears'] ?? [], true)) {
                    $years[] = "Year $year · $count ".($count === 1 ? 'section' : 'sections');
                }
            }
            $records[] = ['id' => 'program:'.$program['code'], 'label' => $program['code'],
                'value' => $program['name'].' · '.($years ? implode(', ', $years) : 'No enabled years')];
        }
        foreach ($setup['headcounts'] as $id => $students) {
            if ($students !== null) {
                $records[] = ['id' => 'headcount:'.$id, 'label' => strtoupper($id).' student count', 'value' => (string) $students];
            }
        }

        return $records;
    }

    public static function subjects(array $initial, array $current): array
    {
        $changes = [];
        $tuki = $initial['subjectEffects'] ?? [];
        $after = $current['subjectEffects'] ?? [];
        foreach (array_keys($tuki + $after) as $id) {
            $effect = $after[$id] ?? $tuki[$id];
            $before = $effect['before'];
            $changes[] = ['id' => $id, 'before' => $before,
                'tuki' => isset($tuki[$id]) ? $tuki[$id]['definition'] : $before,
                'current' => isset($after[$id]) ? $after[$id]['definition'] : $before,
                'terms' => $after[$id]['terms'] ?? $tuki[$id]['terms'] ?? []];
        }

        return $changes;
    }

    public static function changed(array $baseline, array $candidate): bool
    {
        foreach (['cards', 'entries'] as $key) {
            $baseline[$key] = array_column($baseline[$key], null, 'id');
            $candidate[$key] = array_column($candidate[$key], null, 'id');
        }

        return $baseline != $candidate;
    }
}
