<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;
use App\Scheduling\TransferData;

/** Prepare dependent import rows against the same private draft used for review. */
final class IntakeClassRows
{
    public function __construct(private ClassCatalog $catalog) {}

    public function prepare(array $tables, array $details, object $term, array $state, string $purpose): array
    {
        $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
        $existing = TransferData::rows($state, $catalog)['class_cards'];
        $rooms = array_flip($this->catalog->rooms());
        $cards = ['columns' => TransferData::COLUMNS['class_cards'], 'rows' => [], 'sources' => [], 'evidence' => [], 'issues' => []];
        $placements = $tables['class_placements'] ?? ['columns' => [], 'rows' => [], 'sources' => [], 'evidence' => [], 'issues' => []];
        $groups = [];
        $aliases = [];
        foreach ($catalog['references'] as $subject) {
            $aliases[ClassCatalog::key($subject['name'])][] = $subject['code'];
        }
        foreach ($details as &$detail) {
            $alias = $aliases[ClassCatalog::key($detail['subject_code'])] ?? [];
            if (count($alias) === 1) {
                $detail['subject_code'] = $alias[0];
            }
        }
        unset($detail);
        foreach ($placements['rows'] as &$slot) {
            $alias = $aliases[ClassCatalog::key($slot['subject_code'])] ?? [];
            if (count($alias) === 1) {
                $slot['subject_code'] = $alias[0];
            }
        }
        unset($slot);
        foreach ($details as $detail) {
            $groups[$this->key($detail)]['details'][] = $detail;
        }
        foreach ($placements['rows'] as $i => $row) {
            $groups[$this->key($row)]['slots'][$i] = $row;
        }
        foreach ($groups as $group) {
            $slots = $group['slots'] ?? [];
            $parts = [];
            $definitions = $group['details'] ?? [];
            if (! $slots && $purpose !== 'cards') {
                continue;
            }
            $first = array_key_first($slots);
            $row = $definitions[0] ?? reset($slots);
            $evidence = $definitions[0]['evidence'] ?? $placements['evidence'][$first];
            $names = array_column($definitions, 'instructor');
            foreach (array_keys($slots) as $i) {
                if (preg_match('/^Instructor:\s*(.+)$/imu', $placements['evidence'][$i]['raw'] ?? '', $name)) {
                    $names[] = trim($name[1]);
                }
            }
            $names = array_values(array_unique(array_map(ClassCatalog::key(...), $names)));
            $subject = $this->matches($catalog['references'], $row['subject_code'], 'code');
            $sections = $this->matches($catalog['sections'], $row['section'], 'name');
            $faculty = count($names) === 1 ? $this->matches($catalog['faculty'], $names[0], 'name') : [];
            $matches = array_values(array_filter($existing, fn ($card) => $this->key($card) === $this->key($row)));
            $card = count($matches) === 1 ? $matches[0] : null;
            $issue = match (true) {
                count($subject) !== 1 || count($sections) !== 1 => 'Confirm the catalog subject and active section in this semester.',
                collect($definitions)->contains(fn ($detail) => isset($detail['title']) && ClassCatalog::key($detail['title']) !== ClassCatalog::key($subject[0]['name'])) => 'The subject code and title disagree. Confirm the class in the source.',
                count($matches) > 1 => 'Several class cards match. Select the component and lab group.',
                $card && collect($definitions)->contains(fn ($detail) => isset($detail['duration_minutes'])
                    && (int) $detail['duration_minutes'] !== array_sum(explode('|', $card['part_minutes']))) => 'The stated duration differs from the existing card. Confirm the meeting lengths.',
                count($names) > 1 => 'The source gives different instructors for this card. Confirm the assignment.',
                ($names || ! $card) && count($faculty) !== 1 => 'Confirm one active instructor for this class before building or placing it.',
                $card && $faculty && ClassCatalog::key($card['instructor']) !== $names[0] => 'The source instructor differs from the card. Review the reassignment first.',
                ! $card && (! empty($subject[0]['labComponentId']) || ! empty($subject[0]['parentSubjectId'])) => 'Build the lecture with its required lab groups and instructors before placing it.',
                default => null,
            };
            // Include a stable reference before the proposed card exists so a placement can depend on it.
            $id = $card['id'] ?? 'intake-'.substr(hash('sha256', $term->id.'|'.$this->key($row)), 0, 32);
            if (! $issue && ! $card) {
                $total = (int) $subject[0]['minutes'];
                $parts = $slots && $purpose !== 'cards' ? array_map('intval', array_column($slots, 'duration_minutes')) : [$total];
                if (count($parts) > 3 || array_sum($parts) !== $total || in_array(0, $parts, true)
                    || collect($definitions)->contains(fn ($detail) => isset($detail['duration_minutes']) && (int) $detail['duration_minutes'] !== $total)) {
                    $issue = 'The meeting lengths must account for the full catalog duration. Confirm the parts.';
                }
            }
            $groupId = ! $card && $slots && $purpose === 'build-and-place' ? $id : null;
            if ($groupId) {
                $evidence['dependentGroup'] = $groupId;
            }
            if (! $card || $purpose === 'cards') {
                $cards['rows'][] = $card ?? ['id' => $id, 'subject_code' => $row['subject_code'], 'section' => $row['section'],
                    'instructor' => $faculty[0]['name'] ?? '', 'part_minutes' => implode('|', $parts)];
                $cards['sources'][] = $evidence['line'] ?? $placements['sources'][$first] ?? count($cards['rows']);
                $cards['evidence'][] = $evidence;
                $cards['issues'][] = $issue;
            }
            $available = $card ? explode('|', $card['part_minutes']) : array_values(array_column($slots, 'duration_minutes'));
            foreach ($slots as $i => $slot) {
                if ($groupId) {
                    $placements['evidence'][$i]['dependentGroup'] = $groupId;
                }
                $part = array_search($slot['duration_minutes'], $available, true);
                // Duplicate-length existing parts need an identifiable booking or a registrar's choice.
                $ambiguous = $card && count(array_keys($available, $slot['duration_minutes'], true)) > 1;
                if ($ambiguous) {
                    $bookings = array_filter($state['entries'], fn ($entry) => $entry['cardId'] === $id && (int) $slot['weekday'] === $entry['day'] + 1
                        && TransferData::displayTime($entry['start']) === $slot['start_time'] && isset($available[$entry['part']]));
                    if (count($bookings) === 1) {
                        $part = reset($bookings)['part'];
                        $ambiguous = false;
                    } else {
                        $part = false;
                    }
                }
                $placements['issues'][$i] ??= $issue ?? ($ambiguous || $part === false ? 'Confirm which card part matches the source interval.' : null);
                $placements['rows'][$i]['card_id'] = $id;
                $placements['rows'][$i]['part'] = $part === false ? '' : (string) $part;
                $placements['rows'][$i]['room_id'] = $rooms[$slot['room_id']] ?? $slot['room_id'];
                if ($part !== false) {
                    unset($available[$part]);
                }
            }
        }
        $result = $cards['rows'] ? ['class_cards' => $cards] : [];
        if ($purpose !== 'cards') {
            if ($placements['rows']) {
                $placements['columns'] = array_values(array_unique([...$placements['columns'], 'card_id', 'part']));
                $tables['class_placements'] = $placements;
            }
            $result += $tables;
        }

        return $result;
    }

    private function key(array $row): string
    {
        return ReadTools::codeKey($row['subject_code']).'|'.ClassCatalog::key($row['section']);
    }

    private function matches(array $items, string $label, string $field): array
    {
        return array_values(array_filter($items, fn ($item) => $field === 'code'
            ? ReadTools::codeKey($item[$field]) === ReadTools::codeKey($label)
            : ClassCatalog::key($item[$field]) === ClassCatalog::key($label)));
    }
}
