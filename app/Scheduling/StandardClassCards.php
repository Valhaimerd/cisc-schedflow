<?php

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;

class StandardClassCards
{
    public function __construct(private ClassCatalog $catalog, private TermWrites $writes) {}

    public static function pending(object $term, array $state): bool
    {
        return config('scheduling.standard_cards') && in_array((int) $term->semester, [1, 2], true)
            && empty($state['standardCardsProvisioned']) && ! AcademicHorizon::status($term)['closed'];
    }

    public function provisionOpenTerms(): void
    {
        if (! config('scheduling.standard_cards')) {
            return;
        }
        [$year] = AcademicHorizon::current(now());
        $terms = DB::table('scheduling.terms as term')
            ->leftJoin('scheduling.drafts as draft', 'draft.term_id', '=', 'term.id')
            ->whereBetween('term.academic_year_start', [$year, $year + 1])
            ->whereIn('term.semester', [1, 2])->whereNull('term.finalized_at')
            ->where('term.ends_on', '>=', now(AcademicHorizon::TIMEZONE)->toDateString())
            ->whereNull('draft.state->standardCardsProvisioned')->pluck('term.id');
        foreach ($terms as $id) {
            $this->provision($id);
        }
    }

    public function provision(string $termId): array
    {
        return $this->writes->locked($termId, function (object $term) {
            $row = DB::table('scheduling.drafts')->where('term_id', $term->id)->first(['state']);
            $defaults = $this->catalog->defaults();
            $state = $row ? json_decode($row->state, true, flags: JSON_THROW_ON_ERROR) : [
                'setup' => $defaults, 'cards' => [], 'entries' => [], 'suspensions' => [], 'locked' => false, 'externalLocked' => false,
            ];
            if (! self::pending($term, $state)) {
                return $state;
            }

            $state = $this->withTemplates($term, $state);

            $drafts = DB::table('scheduling.drafts');
            $draft = ['state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now()];
            if ($row) {
                $drafts->where('term_id', $term->id)->update($draft);
            } else {
                $drafts->insert(['term_id' => $term->id] + $draft);
            }
            DB::table('scheduling.terms')->where('id', $term->id)->increment('revision');

            return $state;
        });
    }

    /** Build the same starting inventory for editor provisioning and read-only file reviews. */
    public function withTemplates(object $term, array $state): array
    {
        if (! self::pending($term, $state)) {
            return $state;
        }
        $semester = (int) $term->semester;
        $standard = config("scheduling-standard.$semester", []);
        $alternatives = config("scheduling-standard.alternatives.$semester", []);
        $state['setup']['programs'] = $this->partnerSections($state['setup']['programs'], $this->catalog->defaults()['programs'], $standard, $alternatives);
        $state['cards'] = $this->appendTemplates($term, $state, $standard);
        $state['standardCardsProvisioned'] = true;

        return $state;
    }

    private function partnerSections(array $programs, array $defaults, array $standard, array $alternatives): array
    {
        $byCode = array_column($defaults, null, 'code');
        foreach ($programs as &$program) {
            $code = $program['code'];
            if ($program != ($byCode[$code] ?? null)) {
                continue;
            }
            $years = array_keys(($standard[$code] ?? []) + ($alternatives[$code] ?? []));
            sort($years);
            foreach ($years as $year) {
                $program['years'][$year - 1] = 1;
            }
            $program['enabledYears'] = $years;
        }

        return $programs;
    }

    private function appendTemplates(object $term, array $state, array $standard): array
    {
        $catalog = $this->catalog->forTerm($term, $state['setup']);
        $subjects = array_column($catalog['subjects'], null, 'id');
        $cards = $state['cards'];
        $occupied = [];
        foreach ($cards as $card) {
            if ($card['mode'] !== 'schedule' || ! empty($card['lab'])) {
                continue;
            }
            $section = ClassCatalog::key($card['section']);
            $occupied[$section][$card['subjectId'] ?? $card['components']['subject'] ?? ''] = true;
            $occupied[$section][self::codeKey($card['label'])] = true;
            $occupied[$section][ClassCatalog::key($card['subject'])] = true;
        }
        foreach ($catalog['sections'] as $section) {
            $codes = $standard[$section['programs'][0]][$section['year']] ?? [];
            $existing = $occupied[ClassCatalog::key($section['name'])] ?? [];
            foreach ($section['subjectIds'] as $subjectId) {
                $subject = $subjects[$subjectId];
                if (! in_array($subject['source'] ?? '', ['bsit', 'service'], true)
                    || ! in_array(ClassCatalog::standardCode($subject), $codes, true)
                    || isset($existing[$subjectId]) || isset($existing[self::codeKey($subject['code'])])
                    || isset($existing[ClassCatalog::key($subject['name'])])) {
                    continue;
                }
                $cards[] = self::template($term->id, $subject, $section);
            }
        }

        return $cards;
    }

    private static function codeKey(string $value): string
    {
        return str_replace(' ', '', ClassCatalog::key($value));
    }

    private static function template(string $termId, array $subject, array $section): array
    {
        $id = 'standard-'.hash('sha256', "$termId|{$subject['id']}|{$section['id']}");
        $card = [
            'id' => $id, 'standardTemplate' => true, 'mode' => 'schedule',
            'subject' => $subject['name'], 'subjectId' => $subject['id'], 'label' => $subject['code'],
            'section' => $section['name'], 'sectionId' => $section['id'], 'instructor' => '',
            'students' => $section['students'], 'parts' => [$subject['minutes']],
            'components' => ['faculty' => '', 'subject' => $subject['id'], 'section' => $section['id']],
        ];
        if (! empty($subject['external'])) {
            $card['externalSubject'] = true;
        }
        if (! empty($subject['labComponentId'])) {
            $card['requiredLabComponentIds'] = [$subject['labComponentId']];
        }

        return $card;
    }
}
