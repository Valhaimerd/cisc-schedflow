<?php

namespace App\Scheduling;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

class DraftRules
{
    private const CARD_FIELDS = [
        'id', 'mode', 'subject', 'subjectId', 'sectionId', 'componentId', 'externalSubject', 'label', 'instructor',
        'section', 'lab', 'assessmentType', 'proctor', 'parts', 'students', 'components', 'examVenue', 'examSubject',
        'assessmentCatalogFields', 'manualFields', 'roomId', 'externalVenue', 'typedSubject', 'requiredLabComponentIds',
    ];

    public function __construct(private ClassCatalog $catalog) {}

    public static function cardIdentity(array $card): ?string
    {
        $section = $card['sectionId'] ?? ClassCatalog::key($card['section'] ?? '');
        $subject = $card['componentId'] ?? $card['subjectId'] ?? ($card['components']['subject'] ?? '');

        return $section !== '' && $subject !== ''
            ? json_encode([$section, $subject, $card['mode'], $card['assessmentType'] ?? '', $card['lab']['groupId'] ?? ''], JSON_THROW_ON_ERROR)
            : null;
    }

    public static function incompleteClassPackages(array $cards, array $placed, bool $labsOnly = false): array
    {
        $packages = [];
        foreach ($cards as $card) {
            if ($card['mode'] === 'schedule') {
                $packages[$card['lab']['lectureId'] ?? $card['id']][] = $card;
            }
        }

        $incomplete = [];
        foreach ($packages as $lectureId => $group) {
            if (! array_intersect(array_column($group, 'id'), array_keys($placed))) {
                continue;
            }
            $lecture = $cards[$lectureId] ?? null;
            if ($labsOnly && $lecture && count($group) === 1 && empty($lecture['requiredLabComponentIds'])) {
                continue;
            }
            if (! $lecture || array_diff($lecture['requiredLabComponentIds'] ?? [], array_column($group, 'componentId'))
                || array_filter($group, fn (array $card) => array_diff_key($card['parts'], $placed[$card['id']] ?? []))) {
                $incomplete[] = $lecture ?? $group[0];
            }
        }

        return $incomplete;
    }

    public function restore(array $checkpoint, array $current, array $catalog, object $term): array
    {
        $draftCards = array_values(array_filter($current['cards'], fn ($card) => ! empty($card['standardTemplate'])));
        $published = array_filter($checkpoint['cards'], fn ($card) => empty($card['standardTemplate']));
        $identities = array_fill_keys(array_filter(array_map(self::cardIdentity(...), $published)), true);
        $draftCards = array_values(array_filter($draftCards, fn ($card) => ! isset($identities[self::cardIdentity($card)])));
        $checkpoint['cards'] = [...$published, ...$draftCards];
        $sections = array_column($catalog['sections'], null, 'id');
        $subjects = array_column($catalog['references'], null, 'id');
        foreach ($checkpoint['cards'] as &$card) {
            $sectionId = $card['sectionId'] ?? '';
            abort_if($sectionId && ! str_starts_with($sectionId, 'manual-section:') && ! isset($sections[$sectionId]),
                422, "Restore the section {$card['section']} in Class Builder before clearing edits.");
            foreach ([$card['subjectId'] ?? '', $card['componentId'] ?? ''] as $subjectId) {
                abort_if($subjectId && ! isset($subjects[$subjectId]), 422, "Restore the subject {$card['label']} in Class Builder before clearing edits.");
            }
            if (isset($sections[$sectionId]) && empty($card['lab'])) {
                $card['students'] = $sections[$sectionId]['students'];
            }
        }
        unset($card);

        // Validate the checkpoint as a whole so the usual per-card removal rules do not prevent an atomic restore.
        $baseline = array_replace($current, [
            'cards' => $draftCards,
            'entries' => [], 'suspensions' => $checkpoint['suspensions'], 'locked' => false, 'externalLocked' => false,
        ]);
        $restored = $this->schedule($checkpoint, $baseline, $catalog, $term);
        $cards = array_column($restored['cards'], null, 'id');
        $previous = array_column($current['cards'], null, 'id');
        $entries = array_column($restored['entries'], null, 'id');
        $oldEntries = array_column($current['entries'], null, 'id');
        $this->checkLocks($current, $cards, $entries, $previous, $oldEntries, $catalog);
        if ($restored['suspensions'] != $current['suspensions']) {
            abort_if($current['locked'], 422, 'Unlock the schedule before changing suspensions.');
            if ($current['externalLocked']) {
                $before = array_column($current['suspensions'], 'placementIds', 'date');
                $after = array_column($restored['suspensions'], 'placementIds', 'date');
                foreach (array_keys($before + $after) as $date) {
                    $changed = array_merge(array_diff($before[$date] ?? [], $after[$date] ?? []), array_diff($after[$date] ?? [], $before[$date] ?? []));
                    foreach ($changed as $id) {
                        $cardId = ($entries[$id] ?? $oldEntries[$id])['cardId'];
                        abort_if($this->external($cards[$cardId] ?? $previous[$cardId], $catalog), 422, 'Unlock external sources before changing suspensions.');
                    }
                }
            }
        }

        return array_replace($current, Arr::only($restored, ['cards', 'entries', 'suspensions']));
    }

    public static function placementDisplay(array $card): array
    {
        return Arr::only($card, ['mode', 'subject', 'subjectId', 'componentId', 'sectionId', 'externalSubject', 'label',
            'section', 'students', 'instructor', 'proctor', 'assessmentType', 'lab']);
    }

    public function schedule(array $input, array $state, array $catalog, object $term): array
    {
        Validator::make($input, [
            'cards' => 'present|array|list', 'cards.*.id' => 'required|string|max:160|distinct', 'cards.*.mode' => 'required|in:schedule,exam',
            'cards.*.subject' => 'present|string|max:255', 'cards.*.section' => 'present|nullable|string|max:180',
            'cards.*.instructor' => 'present|nullable|string|max:180', 'cards.*.label' => 'present|nullable|string|max:255',
            'cards.*.students' => 'nullable|integer|min:0', 'cards.*.parts' => 'required|array|list|min:1|max:3',
            'cards.*.parts.*' => 'required|integer|min:30|max:720', 'cards.*.subjectId' => 'nullable|string|max:180',
            'cards.*.componentId' => 'nullable|string|max:180', 'cards.*.sectionId' => 'nullable|string|max:180',
            'cards.*.components' => 'nullable|array:faculty,subject,section', 'cards.*.components.*' => 'nullable|string|max:180',
            'cards.*.lab' => 'nullable|array:lectureId,baseSection,groupId',
            'cards.*.lab.lectureId' => 'required_with:cards.*.lab|string|max:160',
            'cards.*.lab.baseSection' => 'required_with:cards.*.lab|string|max:180',
            'cards.*.lab.groupId' => 'required_with:cards.*.lab|string|max:160',
            'cards.*.roomId' => 'nullable|string|max:180', 'cards.*.externalVenue' => 'nullable|array:id,name',
            'cards.*.examVenue' => 'nullable|array:id,name', 'cards.*.externalVenue.*' => 'required|string|max:180',
            'cards.*.examVenue.*' => 'required|string|max:180', 'cards.*.proctor' => 'nullable|string|max:180',
            'cards.*.examSubject' => 'nullable|string|max:255', 'cards.*.assessmentType' => 'nullable|in:Exam,Practical,Quiz,Removal exam',
            'cards.*.requiredLabComponentIds' => 'nullable|array|list', 'cards.*.requiredLabComponentIds.*' => 'required|string|max:180',
            'cards.*.manualFields' => 'nullable|array|list', 'cards.*.manualFields.*' => 'in:section,subject,faculty,proctor',
            'cards.*.assessmentCatalogFields' => 'nullable|array|list', 'cards.*.assessmentCatalogFields.*' => 'in:section,subject,proctor',
            'cards.*.externalSubject' => 'nullable|boolean', 'cards.*.typedSubject' => 'nullable|boolean',
            'entries' => 'present|array|list', 'entries.*.id' => 'required|string|max:190|distinct',
            'entries.*.cardId' => 'required|string|max:160', 'entries.*.part' => 'required|integer|min:0|max:2',
            'entries.*.roomId' => 'required|string|max:180', 'entries.*.day' => 'required|integer|min:0|max:6',
            'entries.*.start' => 'required|numeric|min:7|max:18.5', 'entries.*.date' => 'nullable|date_format:Y-m-d',
        ])->validate();

        $previous = array_column($state['cards'], null, 'id');
        $oldEntries = array_column($state['entries'], null, 'id');
        $raw = array_column($input['cards'], null, 'id');
        $cards = [];
        $rooms = $this->catalog->rooms();
        $identities = [];
        $examPlacementChanged = [];
        $placedCards = array_fill_keys(array_column($state['entries'], 'cardId'), true);
        $removedCards = array_diff_key($previous, $raw);
        foreach (array_intersect_key($removedCards, $placedCards) as $card) {
            abort(422, "Unplace every booking for {$card['subject']} · {$card['section']} before removing its card.");
        }
        $sections = array_column($catalog['sections'], null, 'id');
        $subjects = array_column($catalog['references'], null, 'id');

        $changedLabGroups = [];
        foreach ($removedCards as $card) {
            if (! empty($card['lab'])) {
                $changedLabGroups[$card['lab']['lectureId']] = true;
            }
        }
        foreach ($raw as $id => $card) {
            $card = array_filter(Arr::only($card, self::CARD_FIELDS), fn ($value) => $value !== null);
            $card = array_replace(['label' => '', 'section' => '', 'instructor' => '', 'students' => null], $card);
            $card['parts'] = array_map(intval(...), $card['parts']);
            if (isset($card['components'])) {
                $card['components'] = array_map(fn ($value) => $value ?? '', $card['components']);
            }
            $old = $previous[$id] ?? null;
            if (! empty($old['standardTemplate'])) {
                if ($card == Arr::except($old, ['standardTemplate'])) {
                    $card = $old;
                } else {
                    abort_if($card['instructor'] === '', 422, 'Assign faculty before completing a standard class card.');
                }
            }
            abort_if($old && $old['mode'] !== $card['mode'], 422, 'The card schedule type cannot change.');
            abort_if(isset($removedCards[$card['lab']['lectureId'] ?? '']), 422, 'Remove the lecture and its lab cards together.');
            if ($old && isset($placedCards[$id])) {
                $allowed = $card['mode'] === 'exam' ? ['proctor', 'assessmentCatalogFields'] : [];
                if (! empty($old['externalVenue']) && $card['mode'] === 'schedule') {
                    $allowed = ['instructor', 'components', 'manualFields', 'externalSubject', 'label', 'subject', 'section', 'externalVenue', 'students'];
                    abort_if(($old['externalVenue']['id'] ?? null) !== ($card['externalVenue']['id'] ?? null), 422, 'Unplace this card before changing its venue.');
                }
                abort_if(Arr::except($old, $allowed) != Arr::except($card, $allowed), 422, 'Unplace this card before editing it.');
            }
            if ($card['mode'] === 'schedule' && $card != $old) {
                $this->classCard($card, $raw, $sections, $subjects, $catalog, $rooms, $old);
                $changedLabGroups[$card['lab']['lectureId'] ?? $id] = true;
                if (! empty($old['lab'])) {
                    $changedLabGroups[$old['lab']['lectureId']] = true;
                }
            }
            if ($card['mode'] === 'exam') {
                abort_unless(! empty($card['assessmentType']) && count($card['parts']) === 1
                    && in_array($card['parts'][0], [60, 90, 120, 150, 180], true), 422, 'Choose an assessment type and duration.');
            }
            $key = self::cardIdentity($card);
            if ($key !== null) {
                abort_if(isset($identities[$key]), 422, 'This card already exists.');
                $identities[$key] = true;
            }
            $cards[$id] = $card;
        }
        $this->checkLabGroups($cards, $subjects, $changedLabGroups);

        $entries = [];
        $parts = [];
        foreach ($input['entries'] as $entry) {
            $card = $cards[$entry['cardId']] ?? abort(422, 'Build the card before placing it.');
            abort_if(! empty($card['standardTemplate']), 422, 'Assign faculty before placing a standard class card.');
            $part = (int) $entry['part'];
            $start = (float) $entry['start'];
            $day = (int) $entry['day'];
            $minutes = $card['parts'][$part] ?? null;
            $room = $entry['roomId'];
            $external = $card['mode'] === 'exam' ? ($card['examVenue'] ?? null) : ($card['externalVenue'] ?? null);
            $external = $external && ! isset($rooms[$external['id']]) ? $external : null;
            $old = $oldEntries[$entry['id']] ?? null;
            abort_if($old && ($old['cardId'] !== $card['id'] || $old['part'] !== $part), 422, 'An existing booking belongs to a different card part.');
            $date = $entry['date'] ?? null;
            $changedTime = ! $old || $old['start'] != $start || $old['day'] !== $day || $old['roomId'] !== $room || ($old['date'] ?? null) !== $date;
            abort_if($changedTime && ! empty($card['lab']) && trim($card['instructor']) === '', 422, 'Assign an instructor to this lab before placing it.');
            abort_unless($minutes && ! isset($parts[$card['id']][$part]) && fmod($start, 0.5) === 0.0
                && $start + $minutes / 60 <= 19, 422, 'Choose an available card part and a valid room slot.');
            abort_unless($external ? ($external['id'] === $room && ! empty($external['name'])) : isset($rooms[$room]), 422, 'This card cannot use the selected venue.');
            abort_if(! empty($card['roomId']) && $card['roomId'] !== $room, 422, 'This card requires its assigned room.');
            if ($card['mode'] === 'exam') {
                abort_unless($term->calendar_confirmed && PlacementConflicts::dateInTerm($date, $term, $day), 422, 'Choose a date in the confirmed assessment term.');
                $cisc = array_map(ClassCatalog::key(...), array_column($catalog['faculty'], 'name'));
                abort_if(! $external && ! empty($card['proctor']) && ! in_array(ClassCatalog::key($card['proctor']), $cisc, true), 422, 'Choose a CISC proctor for this room.');
            } else {
                abort_if($date !== null, 422, 'Class placements repeat weekly and do not take an assessment date.');
            }
            $parts[$card['id']][$part] = true;
            $display = self::placementDisplay($card);
            $entries[$entry['id']] = $display + ['id' => $entry['id'], 'cardId' => $card['id'], 'part' => $part,
                'roomId' => $room, 'roomLabel' => $external['name'] ?? $rooms[$room], 'day' => $day,
                'start' => $start, 'end' => $start + $minutes / 60];
            if ($date !== null) {
                $entries[$entry['id']]['date'] = $date;
            }
            if ($external) {
                $entries[$entry['id']] += ['source' => 'partner', 'externalStatus' => 'confirmed'];
            }
            if ($changedTime && $card['mode'] === 'exam') {
                $examPlacementChanged[$card['id']] = true;
            }
        }

        $cardList = array_values($cards);
        $entryList = array_values($entries);
        $isClass = fn ($item) => $item['mode'] === 'schedule';
        $classSourceMayHaveChanged = array_filter($previous, $isClass) != array_filter($cards, $isClass)
            || array_filter(array_diff_key($oldEntries, $entries), $isClass);
        foreach ($cards as $id => $card) {
            if ($card['mode'] !== 'exam') {
                continue;
            }
            if (isset($examPlacementChanged[$id]) || ($previous[$id] ?? null) != $card) {
                $source = AssessmentCatalog::source($card, $cardList, $entryList, $catalog['instructors']);
                abort_unless($source, 422, 'Choose a subject and section with a placed class and an active instructor in this term.');
            }
            if ($classSourceMayHaveChanged && isset($previous[$id])) {
                $this->checkAssessmentDependency($card, $state, $cardList, $entryList);
            }
        }
        $this->checkLocks($state, $cards, $entries, $previous, $oldEntries, $catalog);

        $suspensions = [];
        foreach ($state['suspensions'] as $suspension) {
            $ids = [];
            foreach ($suspension['placementIds'] as $id) {
                if (isset($entries[$id])) {
                    abort_unless(PlacementConflicts::dateInTerm($suspension['date'], $term, $entries[$id]['day']), 422, 'Remove the class suspension before moving this meeting to another day.');
                    $ids[] = $id;
                }
            }
            if ($ids) {
                $suspensions[] = ['date' => $suspension['date'], 'placementIds' => $ids];
            }
        }
        PlacementConflicts::check($entryList);

        return array_replace($state, ['cards' => $cardList, 'entries' => $entryList, 'suspensions' => $suspensions]);
    }

    private function checkAssessmentDependency(array $assessment, array $state, array $cards, array $entries): void
    {
        if (AssessmentCatalog::linkedSource($assessment, $cards, $entries)) {
            return;
        }
        $wasPlaced = AssessmentCatalog::linkedSource($assessment, $state['cards'], $state['entries']);
        $wasRemoved = ! AssessmentCatalog::linkedSource($assessment, $cards)
            && AssessmentCatalog::linkedSource($assessment, $state['cards']);
        if ($wasRemoved || $wasPlaced) {
            $action = $wasRemoved ? 'removing' : 'unplacing';
            abort(422, "Remove {$assessment['subject']} · {$assessment['section']} from Built Assessment Card before {$action} its class.");
        }
    }

    private function classCard(array $card, array $cards, array $sections, array $subjects, array $catalog, array $rooms, ?array $old): void
    {
        $sectionId = $card['sectionId'] ?? '';
        $section = $sections[$sectionId] ?? null;
        $base = $card['lab']['baseSection'] ?? $card['section'];
        abort_if(! empty($sectionId) && (! $section || ClassCatalog::key($section['name']) !== ClassCatalog::key($base)), 422, 'Choose an active section in this term.');
        if (! $section && preg_match('/^(.+) [1-4][a-h]$/iD', $base, $match)) {
            abort_if(in_array(strtoupper($match[1]), $catalog['programCodes'], true), 422, 'Enable this section in Class Builder for the selected term.');
        }
        $subjectId = $card['subjectId'] ?? '';
        $subject = $subjects[$subjectId] ?? null;
        $sameBinding = $old && ($old['subjectId'] ?? '') === $subjectId && ($old['sectionId'] ?? '') === $sectionId;
        abort_if($subjectId !== '' && ! $sameBinding && (! $subject || ! $section || ! in_array($subjectId, $section['subjectIds'], true)), 422, 'This subject is unavailable for the selected section.');
        abort_if(! empty($card['roomId']) && ! isset($rooms[$card['roomId']]), 422, 'Choose a mapped CISC room.');
        $faculty = array_column($catalog['faculty'], 'name', 'id');
        $facultyId = $card['components']['faculty'] ?? '';
        $isCisc = in_array(ClassCatalog::key($card['instructor']), array_map(ClassCatalog::key(...), $faculty), true);
        $ownsSubject = $subject && empty($subject['external']) && empty($subject['custom']) && ($subject['teachingOwner'] ?? '') !== 'external';
        abort_if($facultyId !== '' && (! isset($faculty[$facultyId]) || ClassCatalog::key($faculty[$facultyId]) !== ClassCatalog::key($card['instructor'])), 422, 'Choose an active CISC instructor.');
        abort_if($card['instructor'] !== '' && $ownsSubject && ! $isCisc, 422, 'CISC subjects require CISC faculty.');
        abort_if($card['instructor'] !== '' && $isCisc && $subject && ! empty($subject['external']) && empty($subject['custom']), 422, 'CISC faculty can only teach CISC subjects.');
        abort_unless($ownsSubject || $isCisc || ($section && in_array($section['programs'][0], ['BSIT', 'BSIS'], true)) || isset($rooms[$card['roomId'] ?? '']), 422, 'Choose a CISC room for this card.');

        $duration = array_sum($card['parts']);
        abort_if(array_filter($card['parts'], fn ($part) => $part % 30 !== 0), 422, 'Card duration must use half-hour increments.');
        abort_if(count($card['parts']) > 1 && ! in_array($card['parts'], [[60, 60], [90, 90], [60, 60, 60]], true), 422, 'That card cannot be split into those parts.');
        if (! empty($card['lab'])) {
            $lecture = $cards[$card['lab']['lectureId']] ?? null;
            abort_unless($lecture && empty($lecture['lab']) && $lecture['mode'] === 'schedule'
                && ($lecture['sectionId'] ?? '') === $sectionId && ($lecture['subjectId'] ?? '') === $subjectId
                && ($subject['labComponentId'] ?? null) === ($card['componentId'] ?? '') && $duration === ($subject['labMinutes'] ?? 0)
                && count($card['parts']) === 1 && trim($card['instructor']) !== '', 422, 'Add a valid lab group and instructor.');
        }
    }

    private function checkLabGroups(array $cards, array $subjects, array $changed): void
    {
        $groups = [];
        foreach ($cards as $card) {
            if (! empty($card['lab'])) {
                $groups[$card['lab']['lectureId']][] = $card;
            }
        }
        foreach ($changed as $id => $_) {
            $lecture = $cards[$id] ?? null;
            $component = $subjects[$lecture['subjectId'] ?? '']['labComponentId'] ?? null;
            if (! $component) {
                continue;
            }
            $labs = $groups[$id] ?? [];
            abort_unless(count($labs) >= 1 && count($labs) <= 3 && ($lecture['requiredLabComponentIds'] ?? []) === [$component]
                && ! array_filter($labs, fn ($lab) => ($lab['componentId'] ?? null) !== $component), 422, 'Add the required lab groups before saving.');
            foreach ($labs as $lab) {
                if (! empty($lecture['standardTemplate'])) {
                    abort_if(empty($lab['standardTemplate']), 422, 'Complete the lecture and its labs together.');
                } else {
                    abort_if(trim($lab['instructor']) === '' || ! empty($lab['standardTemplate']), 422, 'Assign an instructor to every lab before completing the class.');
                }
            }
        }
    }

    private function checkLocks(array $state, array $cards, array $entries, array $previous, array $oldEntries, array $catalog): void
    {
        if ($state['locked']) {
            abort_if($entries != $oldEntries, 422, 'Unlock the schedule before changing placements.');
            foreach ($cards + $previous as $id => $card) {
                abort_if($card['mode'] === 'exam' && ($cards[$id] ?? null) != ($previous[$id] ?? null), 422, 'Unlock the schedule before changing assessments.');
            }
        }
        if (! $state['externalLocked']) {
            return;
        }
        foreach ($cards + $previous as $id => $card) {
            $old = $previous[$id] ?? [];
            if ($this->external($card, $catalog) || $this->external($old, $catalog)) {
                abort_if(($cards[$id] ?? null) != ($previous[$id] ?? null), 422, 'Unlock external sources before changing this card.');
                foreach ($entries + $oldEntries as $entryId => $entry) {
                    abort_if($entry['cardId'] === $id && ($entries[$entryId] ?? null) != ($oldEntries[$entryId] ?? null), 422, 'Unlock external sources before moving this booking.');
                }
            }
        }
    }

    public function external(array $card, array $catalog): bool
    {
        $cisc = array_map(ClassCatalog::key(...), array_column($catalog['faculty'], 'name'));
        foreach (['instructor', 'proctor'] as $field) {
            if (! empty($card[$field]) && ! in_array(ClassCatalog::key($card[$field]), $cisc, true)) {
                return true;
            }
        }
        $section = $card['lab']['baseSection'] ?? $card['section'] ?? '';

        return ! empty($card['externalVenue']) || ! empty($card['manualFields']) || ! empty($card['externalSubject'])
            || ($section !== '' && ! preg_match('/^BS(?:IT|IS) /i', $section))
            || (! empty($card['examVenue']['id']) && ! isset($this->catalog->rooms()[$card['examVenue']['id']]));
    }
}
