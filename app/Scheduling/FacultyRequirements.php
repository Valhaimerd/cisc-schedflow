<?php

namespace App\Scheduling;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FacultyRequirements
{
    public function __construct(private ClassCatalog $catalog, private DraftRules $rules) {}

    public function draft(string $term): array
    {
        $state = DB::table('scheduling.drafts')->where('term_id', $term)->value('state');

        return json_decode($state ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    }

    public function options(object $term, array $draft): array
    {
        $catalog = $this->catalog->forTerm($term, $draft['setup'] ?? $this->catalog->defaults());
        $subjects = array_column(array_filter($catalog['subjects'], fn ($subject) => empty($subject['external']) || ! empty($subject['custom'])), null, 'id');
        $sections = [];
        $eligibleSubjects = [];
        foreach ($catalog['sections'] as $section) {
            $eligible = array_intersect_key($subjects, array_fill_keys($section['subjectIds'], true));
            if ($eligible) {
                $sections[] = ['id' => $section['id'], 'name' => $section['name'], 'year' => $section['year']];
                $eligibleSubjects += $eligible;
            }
        }

        return [
            'sections' => $sections,
            'subjects' => array_values(array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'code' => $s['code']], $eligibleSubjects)),
            'years' => array_values(array_unique(array_column($sections, 'year'))),
        ];
    }

    public function sources(array $draft, ?object $release, object $member): array
    {
        $published = FacultyRelease::identities($release);
        $owned = array_filter($published, fn ($meeting) => ($meeting['instructor']['id'] ?? null) === $member->id);
        $publishedParts = array_count_values(array_column($owned, 'cardId'));
        $publishedSources = array_column($owned, 'source', 'cardId');
        $parts = $this->placedParts($draft);
        $sources = [];
        foreach ($draft['cards'] ?? [] as $card) {
            $id = $card['id'];
            if ($card['mode'] !== 'schedule' || ($publishedParts[$id] ?? 0) !== count($card['parts'])
                || ($parts[$id] ?? 0) !== count($card['parts'])) {
                continue;
            }
            $source = self::sourceIdentity($card);
            $released = $publishedSources[$id] ?? null;
            if ($source && $released && $source['sectionId'] === $released['sectionId'] && $source['subjectId'] === $released['subjectId']
                && $source['lab'] === $released['lab'] && $this->teaches($card, $member)
                && AssessmentCatalog::source($source + ['instructor' => $card['instructor'], 'assessmentType' => 'Practical'],
                    [$card], $draft['entries'] ?? [], [$member->name])) {
                $sources[$id] = $released;
            }
        }

        return $sources;
    }

    public static function sourceIdentity(array $card): ?array
    {
        if (empty($card['components'])) {
            return null;
        }
        $section = $card['lab']['baseSection'] ?? $card['section'];
        $subjectId = $card['componentId'] ?? $card['subjectId'] ?? $card['components']['subject'];
        if ($section === '' || $subjectId === '') {
            return null;
        }

        return [
            'id' => $card['id'],
            'sectionId' => $card['sectionId'] ?? 'manual-section:'.ClassCatalog::key($section),
            'subjectId' => $subjectId,
            'subject' => $card['subject'], 'section' => $section,
            'label' => $card['label'], 'lab' => ! empty($card['lab']),
        ];
    }

    public function teaches(array $card, object $member): bool
    {
        $id = $card['components']['faculty'] ?? '';

        return $id !== '' ? $id === $member->id : ClassCatalog::key($card['instructor'] ?? '') === ClassCatalog::key($member->name);
    }

    public function preference(?object $row): ?array
    {
        return $row ? [
            'minSubjects' => (int) $row->min_subjects, 'maxSubjects' => (int) $row->max_subjects,
            'minUnits' => (int) $row->min_units, 'maxUnits' => (int) $row->max_units, 'revision' => (int) $row->revision,
        ] + json_decode($row->choices, true, flags: JSON_THROW_ON_ERROR) : null;
    }

    public function requests(string $term, array $draft, ?object $release, Collection $people, ?object $member = null): array
    {
        $query = DB::table('scheduling.faculty_assessment_requests')->where('term_id', $term)->whereNull('withdrawn_at');
        if ($member) {
            $query->where('faculty_id', $member->id);
        }
        $cards = array_column($draft['cards'] ?? [], null, 'id');
        $published = array_fill_keys(array_column(FacultyRelease::identities($release), 'cardId'), true);
        $placements = $this->placedParts($draft, 'exam');
        $sources = [];
        $builtIdentities = $member ? [] : array_fill_keys(array_filter(array_map(DraftRules::cardIdentity(...), $cards)), true);

        return $query->orderByDesc('created_at')->get()->map(function (object $row) use ($people, $member, $draft, $release, $cards, $published, $placements, $builtIdentities, &$sources) {
            $person = $people->get($row->faculty_id);
            $active = $person && $person->active && $person->cisc;
            if ($active) {
                $sources[$person->id] ??= $this->sources($draft, $release, $person);
            }
            $source = $sources[$row->faculty_id][$row->source_card_id] ?? null;
            $eligible = $source && $source['sectionId'] === $row->section_id && $source['subjectId'] === $row->subject_id
                && (! $source['lab'] || $row->assessment_type === 'Practical');
            $card = $cards[$row->assessment_card_id] ?? null;
            $placed = $card && ($placements[$card['id']] ?? 0) === count($card['parts']);
            $isPublished = isset($published[$row->assessment_card_id]);
            $status = match (true) {
                $isPublished => 'published',
                $member !== null => 'requested',
                ! $eligible => 'review',
                $placed => 'placed',
                $card !== null => 'built',
                default => 'requested',
            };
            $result = [
                'id' => $row->id, 'facultyId' => $row->faculty_id, 'facultyName' => $person?->name ?? 'Former faculty member',
                'type' => $row->assessment_type, 'subject' => $row->subject, 'section' => $row->section,
                'roomType' => $row->room_type, 'status' => $status, 'sourceId' => $row->source_card_id,
                'preferredStartDate' => $row->preferred_start_date, 'preferredEndDate' => $row->preferred_end_date,
                'linked' => $card !== null || $isPublished,
                'revision' => (int) $row->revision,
            ];
            if (! $member) {
                $result['placed'] = $placed;
                $result['alreadyBuilt'] = $result['linked'] || isset($builtIdentities[DraftRules::cardIdentity(self::assessmentIdentity($row))]);
            }
            if (! $member && $active && $eligible) {
                $result['candidates'] = array_values(array_map(
                    fn ($item) => ['id' => $item['id'], 'name' => $item['subject']],
                    array_filter($cards, fn ($item) => $this->matchesRequest($item, $row, $person))
                ));
                $result['assessmentCardId'] = $row->assessment_card_id;
            }

            return $result;
        })->all();
    }

    private static function assessmentIdentity(object $request): array
    {
        return ['mode' => 'exam', 'assessmentType' => $request->assessment_type,
            'sectionId' => $request->section_id, 'subjectId' => $request->subject_id];
    }

    public function buildAssessment(object $term, array $draft, string $requestId, int $revision, string $registrarId): array
    {
        $query = DB::table('scheduling.faculty_assessment_requests')->where(['id' => $requestId, 'term_id' => $term->id]);
        $request = $query->first() ?? abort(404);
        abort_if((int) $request->revision !== $revision, 409, 'The request changed. Reload before building it.');
        abort_if($request->withdrawn_at, 422, 'This request was withdrawn.');
        $release = PublishTerm::latestRelease($term->id);
        $cards = array_column($draft['cards'], null, 'id');
        $identity = DraftRules::cardIdentity(self::assessmentIdentity($request));
        abort_if(isset($cards[$request->assessment_card_id])
            || in_array($request->assessment_card_id, array_column(FacultyRelease::identities($release), 'cardId'), true)
            || in_array($identity, array_map(DraftRules::cardIdentity(...), $cards), true),
            422, 'An assessment card already exists for this subject, section, and type.');

        $member = FacultyAccess::member($term->id, $request->faculty_id);
        $source = $member ? ($this->sources($draft, $release, $member)[$request->source_card_id] ?? null) : null;
        abort_unless($source && $source['sectionId'] === $request->section_id && $source['subjectId'] === $request->subject_id
            && (! $source['lab'] || $request->assessment_type === 'Practical'),
            422, 'This request needs an active instructor and a matching published, fully placed class.');

        $catalog = $this->catalog->forTerm($term, $draft['setup']);
        $class = $cards[$request->source_card_id];
        $subject = array_column($catalog['references'], null, 'id')[$request->subject_id] ?? null;
        $section = array_column($catalog['sections'], null, 'id')[$request->section_id] ?? null;
        $parent = $subject['parentSubjectId'] ?? ($source['lab'] ? ($class['subjectId'] ?? null) : null);
        $subjectName = $subject['name'] ?? $class['subject'];
        $cardId = 'assessment-'.Str::uuid();
        $card = array_replace(self::assessmentIdentity($request), [
            'id' => $cardId, 'subject' => $subjectName.' '.strtolower($request->assessment_type),
            'subjectId' => $parent ?? $request->subject_id, 'componentId' => $parent ? $request->subject_id : null,
            'examSubject' => $subjectName, 'label' => $subject['code'] ?? $class['label'],
            'section' => $section['name'] ?? $source['section'], 'instructor' => $member->name,
            'students' => $section['students'] ?? $class['students'] ?? null,
            'externalSubject' => (bool) ($subject['external'] ?? $class['externalSubject'] ?? false),
            'parts' => [60], 'assessmentCatalogFields' => ['section', 'subject'],
        ]);
        $updated = $this->rules->schedule(['cards' => [$card, ...$draft['cards']], 'entries' => $draft['entries']], $draft, $catalog, $term);
        $query->update(['assessment_card_id' => $cardId, 'reviewed_by' => $registrarId,
            'revision' => $revision + 1, 'updated_at' => now()]);

        return $updated;
    }

    public function matchesRequest(array $card, object $request, object $member): bool
    {
        return $card['mode'] === 'exam' && ($card['assessmentType'] ?? null) === $request->assessment_type
            && ($card['sectionId'] ?? '') === $request->section_id
            && ($card['componentId'] ?? $card['subjectId'] ?? '') === $request->subject_id
            && ClassCatalog::key($card['instructor'] ?? '') === ClassCatalog::key($member->name);
    }

    public function loads(object $term, array $draft, Collection $people): array
    {
        $catalog = $this->catalog->forTerm($term, $draft['setup'] ?? $this->catalog->defaults());
        $subjects = array_column($catalog['references'], null, 'id');
        $loads = [];
        foreach ($people as $person) {
            $lectures = $labs = $uniqueSubjects = [];
            foreach ($draft['cards'] ?? [] as $card) {
                if ($card['mode'] !== 'schedule' || ! $this->teaches($card, $person)) {
                    continue;
                }
                $subjectId = $card['subjectId'] ?? $card['components']['subject'] ?? '';
                $component = $subjects[$card['componentId'] ?? $subjectId] ?? null;
                $subject = $component['parentSubjectId'] ?? $subjectId;
                $section = $card['sectionId'] ?? ClassCatalog::key($card['lab']['baseSection'] ?? $card['section']);
                if ($subject === '' || $section === '') {
                    continue;
                }
                $uniqueSubjects[$subject] = true;
                $minutes = array_sum($card['parts']);
                $key = $subject.'/'.$section;
                if (empty($card['lab'])) {
                    $lectures[$key] = max($lectures[$key] ?? 0, $minutes);
                } else {
                    $key .= '/'.($card['lab']['groupId'] ?? $card['id']);
                    $labs[$key] = max($labs[$key] ?? 0, $minutes);
                }
            }
            $loads[$person->id] = ['subjects' => count($uniqueSubjects), 'units' => (3 * array_sum($lectures) + array_sum($labs)) / 180];
        }

        return $loads;
    }

    private function placedParts(array $draft, string $mode = 'schedule'): array
    {
        $parts = [];
        foreach ($draft['entries'] ?? [] as $entry) {
            if ($entry['mode'] === $mode) {
                $parts[$entry['cardId']][$entry['part']] = true;
            }
        }

        return array_map(count(...), $parts);
    }
}
