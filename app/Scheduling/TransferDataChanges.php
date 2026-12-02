<?php

namespace App\Scheduling;

/** Translate a reviewed spreadsheet row into the same inputs used by the interactive editors. */
class TransferDataChanges
{
    public function __construct(private ClassCatalog $catalog) {}

    public function setup(array $setup, string $dataset, array $row): array
    {
        $programs = array_column($setup['programs'], null, 'code');
        if ($dataset === 'programs') {
            abort_unless(preg_match('/^[A-Z][A-Z0-9-]{1,31}$/iD', $row['code']) && strtoupper($row['code']) !== 'BSIT', 422, 'Enter a valid partner program code.');
            abort_unless($row['name'] !== '' && mb_strlen($row['name']) <= 240, 422, 'Enter the program name (up to 240 characters).');
            $program = $programs[$row['code']] ?? ['code' => $row['code'], 'years' => [0, 0, 0, 0], 'enabledYears' => []];
            $programs[$row['code']] = array_replace($program, ['name' => $row['name']]);
        } else {
            $year = filter_var($row['year'], FILTER_VALIDATE_INT);
            $codeLookup = array_change_key_case(array_combine(array_keys($programs), array_keys($programs)), CASE_UPPER);
            $program = $codeLookup[strtoupper($row['program_code'])] ?? $row['program_code'];
            abort_unless($year >= 1 && $year <= 4 && preg_match('/^[A-H]$/D', $row['letter']), 422, 'Choose year 1–4 and section letter A–H.');
            $id = strtolower($program.$year.$row['letter']);
            abort_unless($id === $row['id'], 422, 'The section ID must match its program, year and letter.');
            abort_unless($program === 'BSIT' || isset($programs[$program]), 422, 'Include the parent program or choose an existing program.');
            $count = ord($row['letter']) - 64;
            $current = $program === 'BSIT' ? $setup['counts'][$year - 1] : $programs[$program]['years'][$year - 1];
            abort_if($count > $current + 1, 422, 'Include each preceding section letter for this program and year.');
            if ($program === 'BSIT') {
                $setup['counts'][$year - 1] = max($current, $count);
            } else {
                $programs[$program]['years'][$year - 1] = max($current, $count);
                $programs[$program]['enabledYears'] = array_values(array_unique([...($programs[$program]['enabledYears'] ?? []), $year]));
                sort($programs[$program]['enabledYears']);
            }
            abort_if($row['students'] !== '' && (! ctype_digit($row['students']) || filter_var($row['students'], FILTER_VALIDATE_INT) === false), 422, 'Enter a whole non-negative student count or leave it blank.');
            $setup['headcounts'][$id] = $row['students'] === '' ? null : (int) $row['students'];
        }
        $setup['programs'] = array_values($programs);

        return $setup;
    }

    public function card(array $r, bool $exam, array $cards, array $catalog): array
    {
        $old = $cards[$r['id']] ?? [];
        abort_if($old && ($old['mode'] === 'exam') !== $exam, 422, 'This ID belongs to a different kind of card.');
        $subjects = array_column($catalog['references'], null, 'id');
        $subject = $this->unique($subjects, $r['subject_code'], ['id', 'code', 'name'], 'subject');
        $section = $this->unique($catalog['sections'], $r['section'], ['id', 'name'], 'section');
        abort_if($r['subject_code'] !== '' && $subject === null, 422, 'The supplied subject is not in this catalog. Correct its code or include its definition.');
        abort_if($r['section'] !== '' && $section === null, 422, 'The supplied section is not active. Correct it or include its setup.');
        $source = $exam && $r['source_card_id'] !== '' ? ($cards[$r['source_card_id']] ?? null) : null;
        if ($exam && $r['source_card_id'] !== '') {
            abort_unless($source && $source['mode'] === 'schedule', 422, 'Include the matching source class card.');
            $sourceId = $source['componentId'] ?? $source['subjectId'] ?? '';
            abort_if(($subject && $subject['id'] !== $sourceId) || ($section && $section['id'] !== ($source['sectionId'] ?? '')), 422, 'The class source and assessment subject/section disagree.');
            $subject = $subjects[$sourceId] ?? $subject;
            $section = $section ?? array_column($catalog['sections'], null, 'id')[$source['sectionId'] ?? ''] ?? null;
        }
        abort_unless($subject && $section, 422, 'Choose a catalog subject and an active section or include their rows.');
        $parent = $subjects[$subject['parentSubjectId'] ?? ''] ?? $subject;
        $instructor = $r['instructor'] ?: ($source['instructor'] ?? '');
        if ($source) {
            abort_unless(ClassCatalog::key($instructor) === ClassCatalog::key($source['instructor']), 422, 'Choose the instructor of the selected class source.');
        }
        $faculty = $this->unique($catalog['faculty'], $instructor, ['id', 'name'], 'instructor');
        if ($faculty) {
            $instructor = $faculty['name'];
        }
        $duration = $r['part_minutes'] ?: ($exam ? '60' : (string) $subject['minutes']);
        abort_unless(preg_match('/^\d+(\|\d+){0,2}$/D', $duration), 422, 'Use minutes such as 180 or 90|90 for a split class.');
        $card = array_replace($old, ['id' => $r['id'], 'mode' => $exam ? 'exam' : 'schedule', 'label' => $subject['code'], 'subject' => $subject['name'],
            'subjectId' => $parent['id'], 'sectionId' => $section['id'], 'section' => $section['name'], 'instructor' => $instructor,
            'students' => $section['students'], 'parts' => array_map('intval', explode('|', $duration))]);
        if ($exam) {
            $card['subjectId'] = $subject['id'];
            if (! empty($subject['parentSubjectId'])) {
                $card['componentId'] = $subject['id'];
            } else {
                unset($card['componentId']);
            }
            $card['assessmentType'] = $r['assessment_type'];
            $card['subject'] = $r['title'] ?: trim($subject['name'].' '.$r['assessment_type']);
            $card['examSubject'] = $subject['name'];
            $card['proctor'] = $r['proctor'];
        } else {
            $card['components'] = ['faculty' => $faculty['id'] ?? '', 'subject' => $parent['id'], 'section' => $section['id']];
            if (! empty($parent['external'])) {
                $card['externalSubject'] = true;
            } else {
                unset($card['externalSubject']);
            }
            if ($r['lecture_id'] !== '') {
                abort_unless(! empty($subject['parentSubjectId']) && $r['group'] !== '', 422, 'A lab requires the lab subject code, lecture ID and group.');
                $card['lab'] = ['lectureId' => $r['lecture_id'], 'baseSection' => $section['name'], 'groupId' => $r['group']];
                $card['section'] = $old['section'] ?? $section['name'];
                $card['componentId'] = $subject['id'];
                unset($card['requiredLabComponentIds']);
            } else {
                abort_if(! empty($subject['parentSubjectId']) || $r['group'] !== '', 422, 'Include the lecture ID when building a lab.');
                unset($card['lab'],$card['componentId'],$card['requiredLabComponentIds']);
                if (! empty($subject['labComponentId'])) {
                    $card['requiredLabComponentIds'] = [$subject['labComponentId']];
                }
            }
        }
        $venue = $r['venue'];
        $externalKey = $exam ? 'examVenue' : 'externalVenue';
        $former = $old[$externalKey] ?? null;
        unset($card[$externalKey],$card['roomId']);
        if ($venue !== '' && strcasecmp($venue, 'Internal') !== 0) {
            $room = $this->room($venue);
            if ($room) {
                if ($exam) {
                    $card['examVenue'] = ['id' => $room, 'name' => $this->catalog->rooms()[$room]];
                } else {
                    $card['roomId'] = $room;
                }
            } else {
                $card[$externalKey] = $former && in_array($venue, [$former['id'], $former['name']], true)
                    ? $former : ['id' => 'external:'.ClassCatalog::key($venue), 'name' => $venue];
            }
        }

        return $card;
    }

    public function placement(array $r, bool $exam, array $cards, array $entries, string $duration): array
    {
        $card = $cards[$r['card_id']] ?? null;
        abort_unless($card && ($card['mode'] === 'exam') === $exam, 422, 'Choose a matching card ID or include that card in the import.');
        $part = $r['part'] === '' ? 0 : filter_var($r['part'], FILTER_VALIDATE_INT);
        abort_unless($part !== false && isset($card['parts'][$part]), 422, 'Choose an existing card part (first part is 0).');
        abort_if($duration !== '' && (float) $duration !== (float) $card['parts'][$part], 422, 'The calendar event duration differs from the card part.');
        $day = filter_var($r['weekday'], FILTER_VALIDATE_INT);
        abort_unless($day >= 1 && $day <= 7, 422, 'Choose weekday 1–7 (Monday–Sunday).');
        abort_unless(preg_match('/^(\d{2}):(00|30)$/D', $r['start_time'], $time), 422, 'Enter a half-hour start time in HH:mm format.');
        $external = $card[$exam ? 'examVenue' : 'externalVenue'] ?? null;
        if ($external && in_array($r['room_id'], [$external['id'], $external['name']], true)) {
            $room = $external['id'];
        } else {
            $room = $this->room($r['room_id']);
        }
        abort_unless($room, 422, 'Choose a mapped room or the card’s off-site venue.');
        $old = $entries[$r['id']] ?? null;
        abort_if($old && $old['mode'] !== $card['mode'], 422, 'This ID belongs to a different schedule.');
        $entry = ['id' => $r['id'], 'cardId' => $card['id'], 'part' => $part, 'roomId' => $room, 'day' => $day - 1, 'start' => (int) $time[1] + (int) $time[2] / 60];
        if ($exam) {
            $entry['date'] = $r['date'];
        }

        return $entry;
    }

    private function room(string $value): ?string
    {
        $rooms = $this->catalog->rooms();
        if (isset($rooms[$value])) {
            return $value;
        }
        foreach ($rooms as $id => $name) {
            if (ClassCatalog::key($value) === ClassCatalog::key($name)) {
                return $id;
            }
        }

        return null;
    }

    private function unique(array $options, string $value, array $fields, string $label): ?array
    {
        if ($value === '') {
            return null;
        }
        $key = ClassCatalog::key($value);
        $matches = [];
        foreach ($options as $option) {
            foreach ($fields as $field) {
                if (ClassCatalog::key($option[$field] ?? '') === $key) {
                    $matches[] = $option;
                    break;
                }
            }
        }
        abort_if(count($matches) > 1, 422, "Ambiguous $label. Choose its stable ID or code.");

        return $matches[0] ?? null;
    }
}
