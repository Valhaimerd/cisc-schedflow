<?php

namespace App\Scheduling;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class StandardClassCards
{
    private const VERSION = 2;

    public function __construct(private ClassCatalog $catalog, private TermWrites $writes) {}

    public static function pending(object $term, array $state): bool
    {
        return config('scheduling.standard_cards') && in_array((int) $term->semester, [1, 2], true)
            && (int) ($state['standardCardsProvisioned'] ?? 0) < self::VERSION && ! AcademicHorizon::status($term)['closed'];
    }

    public function provisionOpenTerms(): void
    {
        if (! config('scheduling.standard_cards')) {
            return;
        }
        [$year] = AcademicHorizon::current(now());
        $terms = DB::table('scheduling.terms as term')
            ->whereBetween('term.academic_year_start', [$year, $year + 1])
            ->whereIn('term.semester', [1, 2])->whereNull('term.finalized_at')
            ->where('term.ends_on', '>=', now(AcademicHorizon::TIMEZONE)->toDateString())
            ->pluck('term.id');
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
        $standard = config('scheduling-standard');
        $yearOnly = $this->yearOnlyLabs($standard);
        $semester = (int) $term->semester;
        if (empty($state['standardCardsProvisioned'])) {
            $state['setup']['programs'] = $this->partnerSections($state['setup']['programs'], $this->catalog->defaults()['programs'],
                $standard[$semester], $standard['alternatives'][$semester] ?? [], $yearOnly);
        }
        $catalog = $this->catalog->forTerm($term, $state['setup']);
        if (empty($state['standardCardsProvisioned'])) {
            $state['cards'] = $this->appendTemplates($term, $state['cards'], $catalog, $standard[$semester], $yearOnly);
        }
        $state['cards'] = $this->attachMissingLabs($state['cards'], $catalog);
        $state['standardCardsProvisioned'] = self::VERSION;

        return $state;
    }

    private function yearOnlyLabs(array $standard): array
    {
        $known = [];
        foreach ([$standard[1], $standard[2], ...array_values($standard['alternatives'])] as $term) {
            foreach ($term as $program => $years) {
                foreach (array_merge(...array_values($years)) as $code) {
                    $known[$program][$code] = true;
                }
            }
        }
        $fallback = [];
        foreach ($this->catalog->baselineSubjects() as $subject) {
            $code = ClassCatalog::standardCode($subject);
            if (empty($subject['labComponentId']) || preg_match('/^it(?:dn|im|sd)/', $code)
                || ! preg_match('/^([1-4])(?:st|nd|rd|th) year$/D', $subject['sourceYear'] ?? '', $year)) {
                continue;
            }
            foreach ($subject['programs'] as $program) {
                if (! isset($known[$program][$code])) {
                    $fallback[$program][(int) $year[1]][] = $code;
                }
            }
        }

        return $fallback;
    }

    private function partnerSections(array $programs, array $defaults, array $standard, array $alternatives, array $yearOnly): array
    {
        $byCode = array_column($defaults, null, 'code');
        foreach ($programs as &$program) {
            $code = $program['code'];
            if ($program != ($byCode[$code] ?? null)) {
                continue;
            }
            $years = array_keys(($standard[$code] ?? []) + ($alternatives[$code] ?? []) + ($yearOnly[$code] ?? []));
            sort($years);
            foreach ($years as $year) {
                $program['years'][$year - 1] = 1;
            }
            $program['enabledYears'] = $years;
        }

        return $programs;
    }

    private function appendTemplates(object $term, array $cards, array $catalog, array $standard, array $yearOnly): array
    {
        $subjects = array_column($catalog['subjects'], null, 'id');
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
            $program = $section['programs'][0];
            $year = $section['year'];
            $codes = [...($standard[$program][$year] ?? []), ...($yearOnly[$program][$year] ?? [])];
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

    private function attachMissingLabs(array $cards, array $catalog): array
    {
        $subjects = array_column($catalog['references'], null, 'id');
        $ids = array_fill_keys(array_column($cards, 'id'), true);
        $linked = [];
        foreach ($cards as $card) {
            if (! empty($card['lab'])) {
                $linked[$card['lab']['lectureId']][$card['componentId'] ?? ''] = true;
            }
        }
        foreach ($cards as $lecture) {
            if (empty($lecture['standardTemplate']) || ! empty($lecture['lab'])) {
                continue;
            }
            $componentId = $lecture['requiredLabComponentIds'][0] ?? '';
            $component = $subjects[$componentId] ?? null;
            $id = $lecture['id'].'-lab-1';
            if (! $component || isset($ids[$id]) || isset($linked[$lecture['id']][$componentId])) {
                continue;
            }
            $cards[] = array_replace(Arr::except($lecture, ['requiredLabComponentIds']), [
                'id' => $id, 'subject' => $component['name'], 'label' => $component['code'],
                'componentId' => $componentId, 'students' => null, 'parts' => [$component['minutes']],
                'lab' => ['lectureId' => $lecture['id'], 'baseSection' => $lecture['section'], 'groupId' => $id],
            ]);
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
