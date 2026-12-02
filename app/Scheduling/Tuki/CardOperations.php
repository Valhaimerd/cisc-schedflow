<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AssessmentCatalog;
use App\Scheduling\ClassCatalog;
use App\Scheduling\DraftRules;
use App\Scheduling\FacultyRequirements;
use App\Scheduling\TransferDataChanges;
use Illuminate\Support\Facades\Validator;

class CardOperations
{
    private const LAB_SUFFIXES = ['', 'x', 'y'];

    public function __construct(private ClassCatalog $catalog, private DraftRules $rules, private TransferDataChanges $changes) {}

    public function apply(object $term, array $state, string $name, array $input): array
    {
        abort_unless(in_array($name, ['build_class', 'edit_class', 'remove_class', 'build_assessment', 'edit_assessment', 'remove_assessment'], true),
            422, 'This card action is unavailable.');
        $cards = array_column($state['cards'], null, 'id');
        $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
        $id = $input['id'] ?? null;
        $original = is_string($id) ? ($cards[$id] ?? null) : null;

        if (str_ends_with($name, '_assessment')) {
            $updated = $this->assessment($state, $name, $input, $original, $cards, $catalog);
        } elseif ($name === 'remove_class') {
            Validator::make(['card' => $input], ['card' => 'required|array:id', 'card.id' => 'required|string|max:160'])->validate();
            abort_unless(($original['mode'] ?? null) === 'schedule', 422, 'Choose an existing class card in this term.');
            abort_if(! empty($original['lab']), 422, 'Choose the lecture to remove its class and lab group together.');
            $updated = array_filter($cards, fn (array $card) => $card['id'] !== $original['id'] && ($card['lab']['lectureId'] ?? null) !== $original['id']);
        } else {
            $build = $name === 'build_class';
            $this->validateClass($input, $build, ! empty($original['lab']));
            if ($build) {
                abort_if($original !== null, 422, 'This card ID already exists. Choose a different ID.');
            } else {
                abort_unless(($original['mode'] ?? null) === 'schedule', 422, 'Choose an existing class card in this term.');
            }
            $updated = $this->classGroup($input, $original, $cards, $catalog);
        }

        return $this->validated($term, $state, $cards, $updated, $catalog);
    }

    private function validateClass(array $input, bool $build, bool $lab): void
    {
        $keys = $lab ? 'id,facultyId,venue,parts' : 'id,subjectId,sectionId,facultyId,venue,parts,labs';
        $required = $build ? 'required' : 'sometimes|required';
        $shape = ['card' => "required|array:$keys", 'card.id' => 'required|string|max:160',
            'card.facultyId' => "$required|string|max:180", 'card.venue' => 'sometimes|nullable|string|max:180',
            'card.parts' => 'sometimes|required|array|list|min:1|max:3', 'card.parts.*' => 'required|integer|between:30,720'];
        if (! $lab) {
            $shape += ['card.subjectId' => "$required|string|max:180", 'card.sectionId' => "$required|string|max:180",
                'card.labs' => 'sometimes|array|list|max:3', 'card.labs.*' => 'required|array:id,subjectId,facultyId,parts,venue',
                'card.labs.*.id' => 'required|string|max:160|distinct', 'card.labs.*.subjectId' => 'required|string|max:180',
                'card.labs.*.facultyId' => 'required|string|max:180', 'card.labs.*.parts' => 'sometimes|required|array|list|size:1',
                'card.labs.*.parts.*' => 'required|integer|between:30,720', 'card.labs.*.venue' => 'sometimes|nullable|string|max:180'];
        }
        Validator::make(['card' => $input], $shape)->validate();
    }

    private function classGroup(array $input, ?array $original, array $cards, array $catalog): array
    {
        $id = $input['id'];
        $parent = $original['lab']['lectureId'] ?? $id;
        $siblings = array_filter($cards, fn (array $card) => ($card['lab']['lectureId'] ?? null) === $parent);
        if ($parent !== $id) {
            $lecture = $cards[$parent] ?? abort(422, 'Choose the lecture for this lab group.');
            $index = array_search($id, array_column(array_values($siblings), 'id'), true);
            $cards[$id] = $this->classCard($input, $original, $cards, $catalog, $lecture, $index);

            return $cards;
        }

        $lecture = $this->classCard($input, $original, $cards, $catalog);
        $cards[$id] = $lecture;
        if (isset($input['labs'])) {
            $labs = array_column($input['labs'], null, 'id');
            abort_if(isset($labs[$id]) || array_intersect_key($labs, array_diff_key($cards, $siblings)), 422,
                'Each lab needs an ID unique to this lecture group.');
            $cards = array_diff_key($cards, array_diff_key($siblings, $labs));
            foreach (array_values($input['labs']) as $index => $lab) {
                $prior = $siblings[$lab['id']] ?? null;
                if ($prior === null || array_key_exists('venue', $input)) {
                    $lab += ['venue' => $this->venue($lecture)];
                }
                $cards[$lab['id']] = $this->classCard($lab, $prior, $cards, $catalog, $lecture, $index);
            }
        } elseif ($siblings) {
            abort_if($lecture['subjectId'] !== $original['subjectId'], 422, 'Choose the lab groups for the new lecture subject.');
            foreach (array_values($siblings) as $index => $lab) {
                if ($lecture['sectionId'] !== $original['sectionId'] || array_key_exists('venue', $input)) {
                    $fields = array_key_exists('venue', $input) ? ['venue' => $input['venue']] : [];
                    $cards[$lab['id']] = $this->classCard($fields + ['id' => $lab['id']], $lab, $cards, $catalog, $lecture, $index);
                }
            }
        }

        return $cards;
    }

    private function classCard(array $input, ?array $before, array $cards, array $catalog, ?array $lecture = null, int $index = 0): array
    {
        $subjectId = $input['subjectId'] ?? $before['componentId'] ?? $before['subjectId'] ?? '';
        $sectionId = $lecture['sectionId'] ?? $input['sectionId'] ?? $before['sectionId'] ?? '';
        $subject = array_column($catalog['references'], null, 'id')[$subjectId] ?? null;
        abort_unless($subject && isset(array_column($catalog['sections'], null, 'id')[$sectionId]), 422, 'Choose an exact subject and active section in this term.');
        abort_if($lecture === null && ! empty($subject['parentSubjectId']), 422, 'Choose the parent subject when building its lecture.');
        if ($lecture !== null) {
            abort_unless(($lecture['requiredLabComponentIds'][0] ?? null) === $subjectId, 422, 'Choose the linked lab component for this lecture.');
        }

        $faculty = $input['facultyId'] ?? '';
        abort_if($faculty !== '' && ! isset(array_column($catalog['faculty'], null, 'id')[$faculty]), 422, 'Choose an active CISC instructor in this term.');
        $sameSubject = $subjectId === ($before['componentId'] ?? $before['subjectId'] ?? null);
        $parts = $input['parts'] ?? ($sameSubject ? $before['parts'] : []);
        $venue = array_key_exists('venue', $input) ? trim($input['venue'] ?? '') : $this->venue($before);
        $priorFaculty = ($before['components']['faculty'] ?? '') ?: ($before['instructor'] ?? '');
        $card = $this->changes->card([
            'id' => $input['id'], 'subject_code' => $subjectId, 'section' => $sectionId,
            'instructor' => $faculty ?: $priorFaculty,
            'part_minutes' => implode('|', $parts), 'lecture_id' => $lecture['id'] ?? '', 'venue' => $venue,
            'group' => $lecture ? ($before['lab']['groupId'] ?? $input['id']) : '',
        ], false, $cards, $catalog);
        $card['manualFields'] ??= [];
        unset($card['standardTemplate']);
        if (isset($input['facultyId'])) {
            $card['manualFields'] = array_values(array_diff($card['manualFields'], ['faculty']));
        }
        if (! empty($subject['custom']) && ! empty($card['components']['faculty'])) {
            unset($card['externalSubject']);
        }

        if ($lecture !== null) {
            $suffix = self::LAB_SUFFIXES[$index];
            $labTitle = 'Lab'.$suffix;
            $card['section'] = $lecture['section'].$suffix;
            $card['subject'] = $lecture['subject'].', '.$labTitle;
            $card['label'] = $sameSubject && $before ? $before['label'] : $subject['code'].($suffix !== '' ? ' '.$labTitle : '');
            $card['students'] = null;
        }

        return $card;
    }

    private function assessment(array $state, string $name, array $input, ?array $before, array $cards, array $catalog): array
    {
        $build = $name === 'build_assessment';
        $remove = $name === 'remove_assessment';
        $keys = $remove ? 'id' : 'id,sourceCardId,assessmentType,minutes,proctorId,venue';
        $rules = ['card' => "required|array:$keys", 'card.id' => 'required|string|max:160'];
        if (! $remove) {
            $required = $build ? 'required' : 'sometimes|required';
            $rules += ['card.sourceCardId' => "$required|string|max:160", 'card.assessmentType' => "$required|in:Exam,Practical,Quiz,Removal exam",
                'card.minutes' => 'sometimes|required|integer|in:60,90,120,150,180',
                'card.proctorId' => 'sometimes|nullable|string|max:180', 'card.venue' => 'sometimes|nullable|string|max:180'];
        }
        Validator::make(['card' => $input], $rules)->validate();
        if ($build) {
            abort_if($before !== null, 422, 'This card ID already exists. Choose a different ID.');
        } else {
            abort_unless(($before['mode'] ?? null) === 'exam', 422, 'Choose an existing assessment card in this term.');
        }
        if ($remove) {
            unset($cards[$input['id']]);

            return $cards;
        }
        abort_if($before && in_array($before['id'], array_column($state['entries'], 'cardId'), true), 422, 'Unplace this assessment before editing it.');

        $source = isset($input['sourceCardId'])
            ? ($cards[$input['sourceCardId']] ?? null)
            : AssessmentCatalog::source($before, $state['cards'], $state['entries'], $catalog['instructors']);
        $identity = $source ? FacultyRequirements::sourceIdentity($source) : null;
        abort_unless(($source['mode'] ?? null) === 'schedule' && $identity, 422, 'Choose an existing source class in this term.');
        $type = $input['assessmentType'] ?? $before['assessmentType'];
        $faculty = array_column($catalog['faculty'], 'name', 'id');
        $teacher = $source['components']['faculty'] ?? '';
        $assessmentSource = ['sectionId' => $identity['sectionId'], 'subjectId' => $identity['subjectId'],
            'instructor' => $source['instructor'], 'assessmentType' => $type];
        abort_unless(
            ($teacher === '' || ClassCatalog::key($faculty[$teacher] ?? '') === ClassCatalog::key($source['instructor']))
            && AssessmentCatalog::source($assessmentSource, [$source], $state['entries'], $catalog['instructors']),
            422,
            'Choose a subject and section with a placed class and an active instructor in this term.',
        );

        $subject = array_column($catalog['references'], null, 'id')[$identity['subjectId']] ?? null;
        $section = array_column($catalog['sections'], null, 'id')[$identity['sectionId']] ?? null;
        $subjectName = $subject['name'] ?? $identity['subject'];
        $parent = $subject['parentSubjectId'] ?? ($identity['lab'] ? ($source['subjectId'] ?? null) : null);
        $proctor = $before['proctor'] ?? '';
        $catalogProctor = in_array('proctor', $before['assessmentCatalogFields'] ?? [], true);
        if (array_key_exists('proctorId', $input)) {
            $catalogProctor = $input['proctorId'] !== null;
            $proctor = $catalogProctor ? ($faculty[$input['proctorId']] ?? abort(422, 'Choose an active CISC proctor.')) : '';
        }

        $card = ['id' => $input['id'], 'mode' => 'exam', 'sectionId' => $identity['sectionId'], 'section' => $section['name'] ?? $identity['section'],
            'subjectId' => $parent ?? $identity['subjectId'], 'componentId' => $parent ? $identity['subjectId'] : null,
            'subject' => $subjectName.' '.strtolower($type), 'label' => $subject['code'] ?? $source['label'], 'examSubject' => $subjectName,
            'instructor' => $source['instructor'], 'externalSubject' => $subject['external'] ?? $source['externalSubject'] ?? null,
            'students' => $section['students'] ?? $source['students'] ?? null, 'proctor' => $proctor,
            'parts' => [(int) ($input['minutes'] ?? $before['parts'][0] ?? 60)], 'assessmentType' => $type,
            'assessmentCatalogFields' => $catalogProctor ? ['section', 'subject', 'proctor'] : ['section', 'subject'],
            'manualFields' => $proctor !== '' && ! $catalogProctor ? ['proctor'] : []];
        $beforeVenue = $before['examVenue'] ?? null;
        $card['examVenue'] = array_key_exists('venue', $input) ? $this->assessmentVenue($input['venue'], $beforeVenue) : $beforeVenue;
        if ($before && ! isset($input['sourceCardId'])) {
            $fields = array_intersect(['parts' => 'minutes', 'examVenue' => 'venue', 'proctor' => 'proctorId'], array_keys($input));
            if (isset($fields['proctor'])) {
                $fields += ['assessmentCatalogFields' => '', 'manualFields' => ''];
            }
            if ($before['assessmentType'] !== $type) {
                $fields += ['assessmentType' => '', 'subject' => ''];
            }
            $card = array_replace($before, array_intersect_key($card, $fields));
        }
        $cards[$input['id']] = $card;

        return $cards;
    }

    private function assessmentVenue(?string $name, ?array $before): ?array
    {
        $key = ClassCatalog::key($name ?? '');
        if ($key === '' || $key === 'internal') {
            return null;
        }
        foreach ($this->catalog->rooms() as $id => $label) {
            if ($key === $id || $key === ClassCatalog::key($label)) {
                return ['id' => $id, 'name' => $label];
            }
        }
        if ($before && in_array($key, array_map(ClassCatalog::key(...), [$before['id'], $before['name']]), true)) {
            return $before;
        }

        return ['id' => 'external:'.$key, 'name' => trim($name)];
    }

    private function venue(?array $card): string
    {
        return $card['roomId'] ?? $card['externalVenue']['name'] ?? '';
    }

    private function validated(object $term, array $state, array $before, array $after, array $catalog): array
    {
        $validated = $this->rules->schedule(['cards' => array_values($after), 'entries' => $state['entries']], $state, $catalog, $term);
        $changed = array_filter($after, fn (array $card) => $card != ($before[$card['id']] ?? null));
        $validated['cards'] = array_map(fn (array $card) => isset($changed[$card['id']]) ? $card : $before[$card['id']], $validated['cards']);
        $entries = array_column($state['entries'], null, 'id');
        $validated['entries'] = array_map(fn (array $entry) => isset($changed[$entry['cardId']]) ? $entry : $entries[$entry['id']], $validated['entries']);

        return $validated;
    }
}
