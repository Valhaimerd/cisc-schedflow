<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

class CatalogSetup
{
    private const PROGRAM = 'required|string|regex:/^[A-Za-z][A-Za-z0-9-]{1,31}$/D';

    public function __construct(private ClassCatalog $catalog, private ClassSetupWrites $writes) {}

    public function apply(object $term, array $state, string $name, array $input): array
    {
        if (str_starts_with($name, 'subject_')) {
            return $this->subject($term, $state, $name, $input);
        }
        $settings = $state['setup'];
        $rules = match ($name) {
            'program_add' => ['code' => self::PROGRAM, 'name' => 'required|string|max:240'],
            'program_remove' => ['code' => self::PROGRAM],
            'program_years' => ['code' => self::PROGRAM, 'years' => 'required|array|list|min:1|max:4',
                'years.*' => 'integer|between:1,4|distinct', 'enabled' => 'required|boolean'],
            'section_count' => ['code' => self::PROGRAM, 'year' => 'required|integer|between:1,4', 'delta' => 'required|integer|in:-1,1'],
            'section_headcount' => ['sectionId' => 'required|string|max:180', 'students' => 'present|nullable|integer|min:0'],
            default => abort(422, 'Choose a supported program or section change.'),
        };
        abort_if(array_diff(array_keys($input), array_map(fn ($key) => explode('.', $key)[0], array_keys($rules))),
            422, 'This program or section change includes an unsupported field.');
        $input = Validator::make($input, $rules)->validate();
        if ($name === 'section_headcount') {
            $catalog = $this->catalog->forTerm($term, $settings);
            abort_unless(in_array($input['sectionId'], array_column($catalog['sections'], 'id'), true), 422, 'Choose an active section in this term.');
            $settings['headcounts'][$input['sectionId']] = $input['students'] === null ? null : (int) $input['students'];

            return $this->writes->sections($term, $state, $settings);
        }

        $code = strtoupper($input['code']);
        $position = array_search($code, array_map(strtoupper(...), array_column($settings['programs'], 'code')), true);
        if ($name === 'program_add') {
            abort_if($code === 'BSIT' || $position !== false, 422, 'That program code already exists.');
            $settings['programs'][] = ['code' => $code, 'name' => trim($input['name']),
                'years' => [0, 0, 0, 0], 'enabledYears' => []];
        } elseif ($code === 'BSIT' && $name === 'section_count') {
            $settings['counts'][$input['year'] - 1] += (int) $input['delta'];
        } else {
            abort_unless($position !== false, 422, 'Choose an existing program in this term.');
            $program = $settings['programs'][$position];
            if ($name === 'program_remove') {
                array_splice($settings['programs'], $position, 1);
            } else {
                $settings['programs'][$position] = $this->changeYears($program, $name, $input);
            }
        }

        return $this->writes->sections($term, $state, $settings);
    }

    private function changeYears(array $program, string $name, array $input): array
    {
        $enabled = $program['enabledYears'] ?? array_map(fn ($index) => $index + 1, array_keys(array_filter($program['years'])));
        if ($name === 'section_count') {
            abort_unless(in_array((int) $input['year'], $enabled), 422, 'Enable the year before adding or removing a section.');
            $program['years'][$input['year'] - 1] += (int) $input['delta'];

            return $program;
        }
        $years = array_map(intval(...), $input['years']);
        foreach ($years as $year) {
            $program['years'][$year - 1] = $input['enabled'] ? max(1, $program['years'][$year - 1]) : 0;
        }
        $enabled = $input['enabled'] ? array_unique([...$enabled, ...$years]) : array_diff($enabled, $years);
        sort($enabled);
        $program['enabledYears'] = $enabled;

        return $program;
    }

    private function subject(object $term, array $state, string $name, array $input): array
    {
        $rules = match ($name) {
            'subject_create' => ['id' => 'required|string|max:180|regex:/^custom-subject:[a-z0-9-]+$/iD',
                'name' => 'required|string|max:255', 'code' => 'required|string|max:45', 'units' => 'required|numeric|min:0|max:12',
                'labMinutes' => 'nullable|integer|in:180'],
            'subject_edit' => ['id' => 'required|string|max:180', 'fields' => 'required|array:name,code,units,labMinutes|min:1'],
            'subject_delete' => ['id' => 'required|string|max:180'],
            default => abort(422, 'Choose a supported subject change.'),
        };
        abort_if(array_diff(array_keys($input), array_keys($rules)), 422, 'This subject change includes an unsupported field.');
        // A validator with an array-key allowlist also rejects unexpected nested fields.
        $input = Validator::make($input, $rules)->validate();
        $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
        $current = array_column($catalog['references'], null, 'id')[$input['id']] ?? null;
        if ($name === 'subject_create') {
            abort_if($current, 422, 'This subject already exists.');
        } else {
            abort_unless(! empty($current['custom']), 422, 'Choose a custom subject in this term.');
        }
        if ($name === 'subject_edit') {
            $input = array_replace(Arr::only($current, ['id', 'name', 'code', 'units', 'labMinutes']), $input['fields']);
        }

        return $this->writes->previewSubject($term, $state, $input, $name === 'subject_delete');
    }
}
