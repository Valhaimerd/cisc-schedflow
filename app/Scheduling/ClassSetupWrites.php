<?php

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ClassSetupWrites
{
    public function __construct(private ClassCatalog $catalog, private StandardClassCards $standard) {}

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
            foreach ($state[$collection] as &$item) {
                $id = $item['sectionId'] ?? ($item['components']['section'] ?? null);
                $name = ClassCatalog::key($item['lab']['baseSection'] ?? $item['section']);
                $usedSection = $withdrawn[$id]['name'] ?? $withdrawnByName[$name] ?? null;
                abort_if($usedSection, 422, "$usedSection is used by a built card or booking.");
                if (preg_match('/^(.+) [1-4][a-h]$/D', $name, $match) && in_array($match[1], $withdrawnPrograms, true)) {
                    abort(422, strtoupper($match[1]).' is used by a built card or booking.');
                }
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
        $known = array_column($this->catalog->forTerm($term, $state['setup'])['references'], null, 'id');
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
            $this->checkSubjectReferences($term, [$id, $current['labComponentId'] ?? "$id:lab"], 'subject');
        } else {
            foreach ($known as $other) {
                abort_if($other['id'] !== $id && str_replace(' ', '', ClassCatalog::key($other['code'])) === str_replace(' ', '', ClassCatalog::key($subject['code'])), 422, 'That subject code already exists.');
            }
            $subject = array_replace($current ?? ['id' => $id, 'kind' => 'subject', 'programs' => [], 'custom' => true], $subject);
            if (! empty($subject['custom'])) {
                $subject['external'] = true;
                if (empty($input['labMinutes']) && ! empty($current['labComponentId'])) {
                    $this->checkSubjectReferences($term, [$current['labComponentId']], 'lab');
                }
                $subject['labMinutes'] = $input['labMinutes'] ?? null;
                $subject['labComponentId'] = $subject['labMinutes'] ? "$id:lab" : null;
                abort_if($subject['labMinutes'] && (float) $subject['units'] !== 3.0, 422, 'A lab requires exactly 3 units.');
            }
            $subject['minutes'] = (int) round(($subject['units'] - (empty($subject['labMinutes']) ? 0 : 1)) * 60);
            abort_if($subject['minutes'] < 30 || $subject['minutes'] % 30 !== 0, 422, 'Choose a valid half-hour duration.');
        }
        $order = ClassCatalog::order($term);
        DB::table('scheduling.subject_revisions')->updateOrInsert(['subject_id' => $id, 'effective_order' => $order], [
            'definition' => $delete ? null : json_encode($subject, JSON_THROW_ON_ERROR),
        ]);
        DB::table('scheduling.terms')->whereRaw('academic_year_start * 3 + semester > ?', [$order])->increment('revision');
    }

    private function checkSubjectReferences(object $term, array $ids, string $label): void
    {
        $drafts = DB::table('scheduling.drafts as draft')->join('scheduling.terms as term', 'term.id', '=', 'draft.term_id')
            ->whereRaw('term.academic_year_start * 3 + term.semester >= ?', [ClassCatalog::order($term)])->pluck('draft.state');
        foreach ($drafts as $json) {
            $state = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            foreach ([...$state['cards'], ...$state['entries']] as $item) {
                $references = [
                    $item['subjectId'] ?? null, $item['componentId'] ?? null, $item['components']['subject'] ?? null,
                    ...($item['requiredLabComponentIds'] ?? []),
                ];
                abort_if(array_intersect($ids, $references), 422, "A built card or booking still uses this $label in this term or a later term.");
            }
        }
    }
}
