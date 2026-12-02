<?php

namespace App\Scheduling;

use App\Scheduling\Tuki\IntakeTransfer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TransferDataImport
{
    public function __construct(private ClassCatalog $catalog, private ClassSetupWrites $setup, private DraftRules $rules, private TransferDataChanges $changes) {}

    /** The caller owns the transaction. A preview always rolls this work back. */
    public function evaluate(object $term, array $input, ?array $selected = null, ?array $source = null, ?array $working = null): array
    {
        $state = $working ?? $this->setup->state($term, includeStandardCards: true);
        $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
        $existing = TransferData::rows($state, $catalog);
        $rows = TransferDataRows::classify(IntakeTransfer::resolveCards($input, $existing), $existing, $term->id);
        if ($source !== null) {
            TransferDataSource::compare($term, $rows, $existing, $source, $state['transferEffects'] ?? []);
        }
        $entries = array_column($state['entries'], null, 'id');
        $cards = array_column($state['cards'], null, 'id');
        foreach ($rows as $key => $row) {
            if ($row['status'] !== 'unchanged' || ! str_ends_with($row['dataset'], '_placements')) {
                continue;
            }
            $event = $row['calendar'];
            $duration = (string) ($event['duration_minutes'] ?? '');
            try {
                if ($duration !== '') {
                    $this->changes->placement($row['after'], $row['dataset'] === 'assessment_placements', $cards, $entries, $duration);
                }
                if (! empty($event['uid'])) {
                    $entry = $entries[$row['after']['id']];
                    $this->calendar($term, $entry, $cards[$entry['cardId']], $event, $state);
                }
            } catch (ValidationException|HttpExceptionInterface $e) {
                self::block($rows, $key, $e);
            }
        }
        $selection = $selected === null ? null : array_flip($selected);
        $groups = [];
        foreach ($rows as $key => $row) {
            if (($selection === null || isset($selection[$key])) && in_array($row['status'], ['ready', 'update'], true)) {
                $groups[$row['dataset']][] = $key;
            }
        }

        $setup = $state['setup'];
        $sections = $groups['sections'] ?? [];
        usort($sections, fn ($a, $b) => strcmp($rows[$a]['after']['id'], $rows[$b]['after']['id']));
        foreach ([...($groups['programs'] ?? []), ...$sections] as $key) {
            try {
                $setup = $this->changes->setup($setup, $rows[$key]['dataset'], $rows[$key]['after']);
            } catch (HttpExceptionInterface|ValidationException $e) {
                self::block($rows, $key, $e);
            }
        }
        if ($setup !== $state['setup']) {
            $state = $this->setup->sections($term, $state, $setup);
        }
        foreach ($groups['subjects'] ?? [] as $key) {
            try {
                $v = $rows[$key]['after'];
                $subject = ['id' => $v['id'], 'code' => $v['code'], 'name' => $v['name'], 'units' => $v['units'], 'labMinutes' => $v['has_lab'] === 'yes' ? 180 : null];
                $known = array_column($catalog['references'], null, 'id')[$v['id']] ?? null;
                abort_if($known && ! TransferData::externalSubject($known), 422, 'Only Class Builder subject definitions are editable here.');
                abort_if($known && empty($known['custom']) && ! empty($known['labComponentId']) !== ($v['has_lab'] === 'yes'), 422, 'This curriculum definition specifies its laboratory.');
                if ($working === null) {
                    $this->setup->subject($term, $state, $subject, false);
                } else {
                    $state = $this->setup->previewSubject($term, $state, $subject, false);
                    $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
                }
            } catch (HttpExceptionInterface|ValidationException $e) {
                self::block($rows, $key, $e);
            }
        }
        $scheduleKeys = [];
        foreach (['class_cards', 'class_placements', 'assessment_cards', 'assessment_placements'] as $dataset) {
            foreach ($groups[$dataset] ?? [] as $key) {
                $scheduleKeys[] = $key;
            }
        }
        if (! $scheduleKeys) {
            return ['rows' => $rows, 'state' => $state];
        }
        $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
        $commands = $this->scheduleInputs($term, $state, $catalog, $scheduleKeys, $rows);
        if ($commands) {
            try {
                $state = $this->applySchedule($state, $catalog, $term, $commands);
            } catch (ValidationException|HttpExceptionInterface $e) {
                // Validate small groups after a failed bulk validation so independent rows stay selectable.
                $batches = [];
                foreach ($commands as $key => $command) {
                    $record = $command['record'];
                    $batch = $command['collection'] === 'cards' ? 'card:'.($record['lab']['lectureId'] ?? $record['id']) : 'placement:'.$key;
                    $batches[$batch][$key] = $command;
                }
                $attempts = 0;
                $state = $this->validateGroups($state, $catalog, $term, array_values($batches), $rows, $attempts);
            }
        }

        return ['rows' => $rows, 'state' => $state];
    }

    private function validateGroups(array $state, array $catalog, object $term, array $groups, array &$rows, int &$attempts): array
    {
        // Try contiguous dependency-ordered groups together. Only split the part with a conflict.
        $commands = array_merge(...$groups);
        if (++$attempts > 128) {
            foreach (array_keys($commands) as $key) {
                $rows[$key]['status'] = 'blocked';
                $rows[$key]['message'] = 'This file has too many conflicting groups to review together. Review a smaller selection.';
            }

            return $state;
        }
        try {
            return $this->applySchedule($state, $catalog, $term, $commands);
        } catch (ValidationException|HttpExceptionInterface $error) {
            if (count($groups) === 1) {
                foreach (array_keys($commands) as $key) {
                    self::block($rows, $key, $error);
                }

                return $state;
            }
        }
        $middle = intdiv(count($groups), 2);
        $state = $this->validateGroups($state, $catalog, $term, array_slice($groups, 0, $middle), $rows, $attempts);

        return $this->validateGroups($state, $catalog, $term, array_slice($groups, $middle), $rows, $attempts);
    }

    private function scheduleInputs(object $term, array $state, array $catalog, array $keys, array &$rows): array
    {
        $cards = array_column($state['cards'], null, 'id');
        $entries = array_column($state['entries'], null, 'id');
        $commands = [];
        foreach ($keys as $key) {
            if (isset($rows[$key]['removeId'])) {
                $id = $rows[$key]['removeId'];
                $commands[$key] = ['collection' => 'entries', 'record' => ['id' => $id], 'remove' => true];
                unset($entries[$id]);

                continue;
            }
            $r = $rows[$key]['after'];
            $dataset = $rows[$key]['dataset'];
            $exam = str_starts_with($dataset, 'assessment');
            try {
                if (str_ends_with($dataset, 'cards')) {
                    if ($exam) {
                        $r['source_card_id'] = $this->sourceForAssessment($r, $cards, $entries, $catalog['instructors']);
                    }
                    $record = $this->changes->card($r, $exam, $cards, $catalog);
                    if ($exam) {
                        $rows[$key]['after']['source_card_id'] = $r['source_card_id'];
                        foreach (['subject_code' => 'label', 'section' => 'section', 'instructor' => 'instructor', 'title' => 'subject'] as $field => $property) {
                            $rows[$key]['after'][$field] = $record[$property];
                        }
                        $rows[$key]['label'] = $record['label'].' · '.$record['section'];
                    }
                    $cards[$record['id']] = $record;
                    $collection = 'cards';
                } else {
                    $calendar = $rows[$key]['calendar'];
                    $record = $this->changes->placement($r, $exam, $cards, $entries, (string) ($calendar['duration_minutes'] ?? ''));
                    if (! empty($calendar['uid'])) {
                        $this->calendar($term, $record, $cards[$record['cardId']], $calendar, $state);
                    }
                    $entries[$record['id']] = $record;
                    $collection = 'entries';
                }
                $commands[$key] = compact('record', 'collection');
            } catch (ValidationException|HttpExceptionInterface $e) {
                self::block($rows, $key, $e);
            }
        }

        return $commands;
    }

    private function sourceForAssessment(array $row, array $cards, array $entries, array $instructors): string
    {
        $placed = [];
        foreach ($entries as $entry) {
            $placed[$entry['cardId']][$entry['part']] = true;
        }
        $eligible = array_filter($cards, fn ($card) => $card['mode'] === 'schedule'
            && in_array($card['instructor'], $instructors, true)
            && count($placed[$card['id']] ?? []) === count($card['parts'])
            && (empty($card['lab']) || $row['assessment_type'] === 'Practical'));
        if ($row['source_card_id'] !== '') {
            abort_unless(isset($eligible[$row['source_card_id']]), 422, 'The source class must be fully placed with an active instructor. A laboratory assessment must be Practical.');

            return $row['source_card_id'];
        }
        $sources = array_filter($eligible, fn ($card) => in_array(ClassCatalog::key($row['section']), [
            ClassCatalog::key($card['lab']['baseSection'] ?? $card['section']), ClassCatalog::key($card['sectionId'] ?? ''),
        ], true)
            && ClassCatalog::key($card['label']) === ClassCatalog::key($row['subject_code'])
            && ($row['instructor'] === '' || ClassCatalog::key($row['instructor']) === ClassCatalog::key($card['instructor'])));
        abort_unless(count($sources) === 1, 422, 'Choose a placed source class ID with an active instructor.');

        return reset($sources)['id'];
    }

    private function calendar(object $term, array $entry, array $card, array $event, array $state): void
    {
        $end = $entry['start'] + $card['parts'][$entry['part']] / 60;
        abort_if(! empty($event['end_time']) && $event['end_time'] !== TransferData::displayTime($end), 422, 'The calendar end time differs from the card duration.');
        if ($card['mode'] !== 'schedule') {
            return;
        }
        $day = $entry['day'] + 1;
        $start = CarbonImmutable::parse($term->starts_on, AcademicHorizon::TIMEZONE);
        $end = CarbonImmutable::parse($term->ends_on, AcademicHorizon::TIMEZONE);
        $first = $start->addDays(($day - $start->dayOfWeekIso + 7) % 7);
        $last = $end->subDays(($end->dayOfWeekIso - $day + 7) % 7);
        $exclusions = DB::table('scheduling.term_non_teaching_dates')->where('term_id', $term->id)->pluck('date')->all();
        foreach ($state['suspensions'] as $suspension) {
            if (in_array($entry['id'], $suspension['placementIds'], true)) {
                $exclusions[] = $suspension['date'];
            }
        }
        $expected = array_values(array_unique(array_filter($exclusions, fn ($d) => $d >= $first->toDateString() && $d <= $last->toDateString() && CarbonImmutable::parse($d)->dayOfWeekIso === $day)));
        $actual = array_filter(explode(',', (string) ($event['excluded_dates'] ?? '')));
        sort($actual);
        sort($expected);
        abort_unless(($event['series_start'] ?? '') === $first->toDateString() && ($event['series_until'] ?? '') >= $last->toDateString()
            && ($event['series_until'] ?? '') <= $end->toDateString() && $actual === $expected, 422, 'The calendar series must cover this term and match its non-teaching dates.');
    }

    private function applySchedule(array $state, array $catalog, object $term, array $commands): array
    {
        $input = ['cards' => array_column($state['cards'], null, 'id'), 'entries' => array_column($state['entries'], null, 'id')];
        foreach ($commands as $cmd) {
            if (! empty($cmd['remove'])) {
                unset($input[$cmd['collection']][$cmd['record']['id']]);
            } else {
                $input[$cmd['collection']][$cmd['record']['id']] = $cmd['record'];
            }
        }

        return $this->rules->schedule(array_map(array_values(...), $input), $state, $catalog, $term);
    }

    private static function block(array &$rows, string $key, ValidationException|HttpExceptionInterface $e): void
    {
        $rows[$key]['status'] = 'blocked';
        $rows[$key]['message'] = $e instanceof ValidationException ? (collect($e->errors())->flatten()->first() ?? $e->getMessage()) : $e->getMessage();
    }
}
