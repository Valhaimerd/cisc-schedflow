<?php

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;

class ClassCatalog
{
    private array $baseline;

    public function __construct()
    {
        $this->baseline = json_decode(file_get_contents(resource_path('scheduling/catalog.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function order(object $term): int
    {
        return $term->academic_year_start * 3 + $term->semester;
    }

    public static function key(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value));
    }

    public function defaults(): array
    {
        return $this->baseline['defaults'];
    }

    public function baselineSubjects(): array
    {
        return $this->baseline['definitions'];
    }

    public static function standardCode(array $subject): string
    {
        return explode(':', $subject['id'], 2)[1] ?? '';
    }

    public function rooms(): array
    {
        return array_column($this->baseline['rooms'], 'name', 'id');
    }

    public function subjectDefinitions(object $term, array $subjectEffects = []): array
    {
        $definitions = array_column($this->baseline['definitions'], null, 'id');
        $order = self::order($term);
        $revisions = DB::table('scheduling.subject_revisions')->where('effective_order', '<=', $order)
            ->orderBy('effective_order')->get();
        foreach ($revisions as $row) {
            $effect = $subjectEffects[$row->subject_id] ?? null;
            if ($effect && (int) $row->effective_order > ($effect['effectiveOrder'] ?? $order)) {
                // A later effective definition for this ID takes precedence.
                unset($subjectEffects[$row->subject_id]);
            }
            if ($row->definition === null) {
                unset($definitions[$row->subject_id]);
            } else {
                $subject = json_decode($row->definition, true, flags: JSON_THROW_ON_ERROR);
                if (! empty($subject['custom'])) {
                    $subject['external'] = true;
                }
                $definitions[$row->subject_id] = $subject;
            }
        }
        foreach ($subjectEffects as $id => $effect) {
            if (($effect['effectiveOrder'] ?? $order) > $order) {
                continue;
            }
            if ($effect['definition'] === null) {
                unset($definitions[$id]);
            } else {
                $definitions[$id] = $effect['definition'];
            }
        }
        foreach ($definitions as $id => $subject) {
            if (! empty($subject['parentSubjectId']) && ($definitions[$subject['parentSubjectId']]['labComponentId'] ?? null) !== $id) {
                unset($definitions[$id]);
            }
            if (! empty($subject['labComponentId']) && ! isset($definitions[$subject['labComponentId']])) {
                $definitions[$subject['labComponentId']] = array_replace($subject, [
                    'id' => $subject['labComponentId'], 'code' => $subject['code'].' Lab', 'name' => $subject['name'].', Lab',
                    'parentSubjectId' => $id, 'minutes' => $subject['labMinutes'], 'units' => 0, 'labComponentId' => null, 'labMinutes' => null,
                ]);
            }
        }

        return $definitions;
    }

    public function forTerm(object $term, array $setup, array $subjectEffects = []): array
    {
        $definitions = $this->subjectDefinitions($term, $subjectEffects);
        $programs = [['code' => 'BSIT', 'years' => $setup['counts']], ...$setup['programs']];
        $subjects = array_values(array_filter($definitions, fn (array $subject) => empty($subject['parentSubjectId'])));
        $semester = (int) $term->semester;
        $standard = config('scheduling.standard_cards') ? config("scheduling-standard.$semester", []) : [];
        $alternatives = config('scheduling.standard_cards') ? config("scheduling-standard.alternatives.$semester", []) : [];
        $sections = [];
        foreach ($programs as $program) {
            foreach ($program['years'] as $index => $count) {
                $year = $index + 1;
                $options = [...($standard[$program['code']][$year] ?? []), ...($alternatives[$program['code']][$year] ?? [])];
                for ($letter = 0; $letter < $count; $letter++) {
                    $suffix = $year.chr(65 + $letter);
                    $id = strtolower($program['code'].$suffix);
                    $eligible = array_filter($subjects, fn ($subject) => $this->offered($subject, $program['code'], $year, $id, $semester, $options));
                    $sections[] = ['id' => $id, 'kind' => 'section', 'name' => $program['code'].' '.$suffix,
                        'programs' => [$program['code']], 'year' => $year,
                        'yearLevel' => ['First year', 'Second year', 'Third year', 'Fourth year'][$index],
                        'students' => $setup['headcounts'][$id] ?? null, 'subjectIds' => array_column($eligible, 'id')];
                }
            }
        }

        $people = DB::table('scheduling.term_faculty')->where('term_id', $term->id)->where('active', true)->orderBy('name')->get();
        $faculty = $people->where('cisc', true)->map(fn ($person) => [
            'id' => $person->id, 'name' => $person->name, 'kind' => 'faculty', 'focus' => '', 'programs' => ['BSIT'],
        ])->values()->all();

        return ['authoritative' => true, 'subjects' => $subjects, 'references' => array_values($definitions), 'sections' => $sections,
            'programCodes' => array_column($programs, 'code'), 'defaults' => [], 'offerings' => [], 'faculty' => $faculty,
            'instructors' => $people->pluck('name')->all()];
    }

    private function offered(array $subject, string $program, int $year, string $section, int $semester, array $options): bool
    {
        if (! empty($subject['custom'])) {
            return true;
        }
        if (! in_array($program, $subject['programs'], true)) {
            return false;
        }
        $matching = array_filter($this->baseline['rules'], fn ($rule) => $rule['subjectId'] === $subject['id'] && $rule['program'] === $program);
        if ($matching) {
            $applicable = array_filter($matching, fn ($rule) => $rule['year'] === $year && empty($rule['track']) && empty($rule['cohort'])
                && (empty($rule['semester']) || $rule['semester'] === $semester));
            $specific = array_filter($applicable, fn ($rule) => in_array($section, $rule['sectionIds'] ?? [], true));
            $chosen = $specific ?: array_filter($applicable, fn ($rule) => empty($rule['sectionIds']));

            if ($chosen) {
                return ! array_filter($chosen, fn ($rule) => ! empty($rule['excluded']));
            }

            return in_array(self::standardCode($subject), $options, true);
        }
        if (in_array(self::standardCode($subject), $options, true)) {
            return true;
        }
        preg_match_all('/([1-4])(?:st|nd|rd|th) year/', $subject['sourceYear'] ?? '', $years);

        return in_array((string) $year, $years[1], true);
    }
}
