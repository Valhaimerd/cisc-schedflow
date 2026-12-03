<?php

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ClassSetupWrites
{
    public function __construct(private ClassCatalog $catalog, private StandardClassCards $standard) {}

    public function save(string $term, array $state, string $owner): void
    {
        DB::table('scheduling.drafts')->updateOrInsert(['term_id' => $term], [
            'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now(), 'updated_by' => $owner,
        ]);
    }

    public function state(object $row, bool $includeStandardCards = false): array
    {
        $saved = DB::table('scheduling.drafts')->where('term_id', $row->id)->value('state');

        $state = $saved ? json_decode($saved, true, flags: JSON_THROW_ON_ERROR) : [
            'setup' => $this->catalog->defaults(), 'cards' => [], 'entries' => [], 'suspensions' => [],
            'locked' => false, 'externalLocked' => false,
        ];

        return $includeStandardCards ? $this->standard->withTemplates($row, $state) : $state;
    }

    public function sections(object $term, array $state, array $input): array
    {
        $setup = Validator::make($input, [
            'counts' => 'required|array|list|size:4', 'counts.*' => 'required|integer|between:0,8',
            'programs' => 'present|array|list', 'programs.*' => 'array:code,name,years,enabledYears',
            'programs.*.code' => ['required', 'distinct', 'not_in:BSIT', 'regex:/^[A-Za-z][A-Za-z0-9-]{1,31}$/D'],
            'programs.*.name' => 'required|string|max:240', 'programs.*.years' => 'required|array|list|size:4',
            'programs.*.years.*' => 'required|integer|between:0,8', 'programs.*.enabledYears' => 'nullable|array|list',
            'programs.*.enabledYears.*' => 'required|integer|between:1,4',
            'headcounts' => 'present|array', 'headcounts.*' => 'nullable|integer|min:0',
        ])->validate();
        $previousCatalog = $this->catalog->forTerm($term, $state['setup']);
        $state['setup'] = array_replace($state['setup'], $setup);
        $sections = array_column($this->catalog->forTerm($term, $state['setup'])['sections'], null, 'id');
        $withdrawn = array_diff_key(array_column($previousCatalog['sections'], null, 'id'), $sections);
        $withdrawnNames = array_column($withdrawn, 'name');
        $withdrawnByName = array_combine(array_map(ClassCatalog::key(...), $withdrawnNames), $withdrawnNames);
        $remainingPrograms = array_map(ClassCatalog::key(...), array_column($setup['programs'], 'code'));
        $withdrawnPrograms = array_diff(array_map(ClassCatalog::key(...), $previousCatalog['programCodes']), [...$remainingPrograms, 'bsit']);

        foreach (['cards', 'entries'] as $collection) {
            foreach ($state[$collection] as $item) {
                $id = $item['sectionId'] ?? ($item['components']['section'] ?? null);
                $name = ClassCatalog::key($item['lab']['baseSection'] ?? $item['section']);
                $usedSection = $withdrawn[$id]['name'] ?? $withdrawnByName[$name] ?? null;
                abort_if($usedSection, 422, "$usedSection is used by a built card or booking.");
                if (preg_match('/^(.+) [1-4][a-h]$/D', $name, $match) && in_array($match[1], $withdrawnPrograms, true)) {
                    abort(422, strtoupper($match[1]).' is used by a built card or booking.');
                }
            }
        }

        return $this->applyHeadcounts($state, $sections);
    }

    /** Recheck the final references, then prepare matching saved counts for schedule validation. */
    public function baselineForCandidateSections(object $term, array $baseline, array $candidate): array
    {
        $validated = $this->sections($term, array_replace($candidate, ['setup' => $baseline['setup']]), $candidate['setup']);
        abort_unless($validated['setup'] == $candidate['setup'], 422, 'The proposed section setup contains an unsupported change.');
        abort_unless($validated['cards'] == $candidate['cards'] && $validated['entries'] == $candidate['entries'],
            422, 'Review the section headcounts against the affected cards and bookings.');
        $sections = array_column($this->catalog->forTerm($term, $candidate['setup'])['sections'], null, 'id');

        return $this->applyHeadcounts($baseline, $sections);
    }

    private function applyHeadcounts(array $state, array $sections): array
    {
        foreach (['cards', 'entries'] as $collection) {
            foreach ($state[$collection] as &$item) {
                $id = $item['sectionId'] ?? ($item['components']['section'] ?? null);
                if ($id && isset($sections[$id]) && empty($item['lab'])) {
                    $item['students'] = $sections[$id]['students'];
                }
            }
            unset($item);
        }

        return $state;
    }

    public function subject(object $term, array $state, array $input, bool $delete): void
    {
        $effect = $this->subjectDefinition($term, $state, $input, $delete);
        $this->writeSubject($term, $effect);
        DB::table('scheduling.terms')->whereRaw('academic_year_start * 3 + semester > ?', [ClassCatalog::order($term)])->increment('revision');
    }

    public function previewSubject(object $term, array $state, array $input, bool $delete): array
    {
        $effect = $this->subjectDefinition($term, $state, $input, $delete);
        $id = $effect['id'];
        $effects = $state['subjectEffects'] ?? [];
        $later = $this->laterTerms($term);
        $existing = $effects[$id] ?? null;
        if ($existing) {
            $effect['before'] = $existing['before'];
            $effect['terms'] = $existing['terms'];
        } else {
            $effect['terms'] = $later;
        }
        if ($effect['before'] == $effect['definition']) {
            unset($effects[$id]);
        } else {
            $effect['effectiveOrder'] = ClassCatalog::order($term);
            $effects[$id] = $effect;
        }
        unset($state['subjectEffects']);
        if ($effects) {
            $this->checkLaterSubjectCodes($effects, $later);
            $state['subjectEffects'] = $effects;
        }

        return $state;
    }

    public function subjectEffectsCurrent(object $term, array $effects): bool
    {
        if (! $effects) {
            return true;
        }
        $later = $this->laterTerms($term);
        foreach ($effects as $effect) {
            if ($effect['terms'] != $later) {
                return false;
            }
        }

        return true;
    }

    /** The caller owns the same term write lock used for manual subject changes. */
    public function commitSubjectEffects(object $term, array $candidate): array
    {
        $effects = $candidate['subjectEffects'] ?? [];
        unset($candidate['subjectEffects']);
        if (! $effects) {
            return $candidate;
        }
        abort_unless($this->subjectEffectsCurrent($term, $effects), 409,
            'A later term changed while this subject revision was pending. Decline and review the current draft.');
        $later = reset($effects)['terms'];
        $canonical = $this->catalog->subjectDefinitions($term);
        foreach ($effects as $id => $effect) {
            abort_unless(($canonical[$id] ?? null) == $effect['before'], 409, 'The subject definition changed while this revision was pending.');
            $predecessor = $candidate + ['subjectEffects' => array_diff_key($effects, [$id => true])];
            $reviewed = $this->subjectDefinition($term, $predecessor, $effect['definition'] ?? ['id' => $id], $effect['definition'] === null);
            abort_unless($reviewed['definition'] == $effect['definition'], 409, 'The subject definition needs a fresh review.');
        }
        $this->checkLaterSubjectCodes($effects, $later);
        foreach ($effects as $effect) {
            $this->writeSubject($term, $effect);
        }
        DB::table('scheduling.terms')->whereIn('id', array_column($later, 'id'))->increment('revision');

        return $candidate;
    }

    private function laterTerms(object $term): array
    {
        return DB::table('scheduling.terms')->whereRaw('academic_year_start * 3 + semester > ?', [ClassCatalog::order($term)])
            ->orderBy('academic_year_start')->orderBy('semester')->get(['id', 'revision', 'academic_year_start', 'semester'])
            ->map(fn (object $row) => ['id' => $row->id, 'revision' => (int) $row->revision,
                'year' => (int) $row->academic_year_start, 'semester' => (int) $row->semester])->all();
    }

    private function subjectDefinition(object $term, array $state, array $input, bool $delete): array
    {
        $known = $this->catalog->subjectDefinitions($term, $state['subjectEffects'] ?? []);
        $subject = Validator::make($input, $delete ? ['id' => 'required|string|max:180'] : [
            'id' => 'required|string|max:180', 'name' => 'required|string|max:255', 'code' => 'required|string|max:45',
            'units' => 'required|numeric|min:0|max:12', 'labMinutes' => 'nullable|integer|in:180',
        ])->validate();
        $id = $subject['id'];
        $current = $known[$id] ?? null;
        abort_if(! $current && ! preg_match('/^custom-subject:[a-z0-9-]+$/iD', $id), 422, 'Choose a subject from the catalog.');
        abort_if(! empty($current['parentSubjectId']), 422, 'Edit this lab through its subject.');
        if ($delete) {
            abort_unless(! empty($current['custom']), 422, 'Only custom subjects can be deleted.');
            $this->checkSubjectReferences($term, $state, [$id, $current['labComponentId'] ?? "$id:lab"], 'subject');
        } else {
            foreach ($known as $other) {
                abort_if($other['id'] !== $id && str_replace(' ', '', ClassCatalog::key($other['code'])) === str_replace(' ', '', ClassCatalog::key($subject['code'])), 422, 'That subject code already exists.');
            }
            $subject = array_replace($current ?? ['id' => $id, 'kind' => 'subject', 'programs' => [], 'custom' => true], $subject);
            if (! empty($subject['custom'])) {
                $subject['external'] = true;
                if (empty($input['labMinutes']) && ! empty($current['labComponentId'])) {
                    $this->checkSubjectReferences($term, $state, [$current['labComponentId']], 'lab');
                }
                $subject['labMinutes'] = $input['labMinutes'] ?? null;
                $subject['labComponentId'] = $subject['labMinutes'] ? "$id:lab" : null;
                abort_if($subject['labMinutes'] && (float) $subject['units'] !== 3.0, 422, 'A lab requires exactly 3 units.');
            }
            $subject['minutes'] = (int) round(($subject['units'] - (empty($subject['labMinutes']) ? 0 : 1)) * 60);
            abort_if($subject['minutes'] < 30 || $subject['minutes'] % 30 !== 0, 422, 'Choose a valid half-hour duration.');
        }

        return ['id' => $id, 'before' => $current, 'definition' => $delete ? null : $subject];
    }

    private function checkLaterSubjectCodes(array $effects, array $later): void
    {
        $changedCodes = array_keys(array_filter($effects, fn ($effect) => $effect['definition'] !== null
            && ($this->subjectCode($effect['before']) !== $this->subjectCode($effect['definition'])
                || ($effect['before']['labComponentId'] ?? null) !== ($effect['definition']['labComponentId'] ?? null))));
        if (! $changedCodes) {
            return;
        }
        foreach ($later as $term) {
            $row = (object) ['academic_year_start' => $term['year'], 'semester' => $term['semester']];
            $before = $this->catalog->subjectDefinitions($row);
            $after = $this->catalog->subjectDefinitions($row, $effects);
            $codes = array_map($this->subjectCode(...), $after);
            $claims = array_count_values($codes);
            foreach ($changedCodes as $id) {
                foreach (array_filter([$id, $after[$id]['labComponentId'] ?? null]) as $affected) {
                    $code = $codes[$affected] ?? null;
                    if ($code === null || $code === $this->subjectCode($before[$affected] ?? null)) {
                        continue;
                    }
                    abort_if($claims[$code] > 1, 422, "That subject code already exists in AY {$term['year']} semester {$term['semester']}.");
                }
            }
        }
    }

    private function subjectCode(?array $subject): string
    {
        return str_replace(' ', '', ClassCatalog::key($subject['code'] ?? ''));
    }

    private function writeSubject(object $term, array $effect): void
    {
        DB::table('scheduling.subject_revisions')->updateOrInsert(['subject_id' => $effect['id'], 'effective_order' => ClassCatalog::order($term)], [
            'definition' => $effect['definition'] === null ? null : json_encode($effect['definition'], JSON_THROW_ON_ERROR),
        ]);
    }

    private function checkSubjectReferences(object $term, array $state, array $ids, string $label): void
    {
        $drafts = DB::table('scheduling.drafts as draft')->join('scheduling.terms as term', 'term.id', '=', 'draft.term_id')
            ->whereRaw('term.academic_year_start * 3 + term.semester > ?', [ClassCatalog::order($term)])->pluck('draft.state');
        foreach ($drafts->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))->prepend($state) as $draft) {
            foreach ([...$draft['cards'], ...$draft['entries']] as $item) {
                $references = [
                    $item['subjectId'] ?? null, $item['componentId'] ?? null, $item['components']['subject'] ?? null,
                    ...($item['requiredLabComponentIds'] ?? []),
                ];
                abort_if(array_intersect($ids, $references), 422, "A built card or booking still uses this $label in this term or a later term.");
            }
        }
    }
}
