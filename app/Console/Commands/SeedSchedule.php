<?php

namespace App\Console\Commands;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassCatalog;
use App\Scheduling\PlacementConflicts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use JsonException;

class SeedSchedule extends Command
{
    protected $signature = 'schedule:seed {manifest : Local JSON file with confirmed term dates and faculty}';

    protected $description = 'Load approved Stage 1 calendars and active faculty';

    public function handle(AcademicHorizon $horizon): int
    {
        $path = $this->argument('manifest');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('The scheduling manifest is unavailable.');

            return self::FAILURE;
        }

        try {
            $input = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->error('The scheduling manifest is not valid JSON.');

            return self::FAILURE;
        }
        $validator = Validator::make(is_array($input) ? $input : [], [
            'terms' => 'required|array|list', 'terms.*.year' => 'required|integer|between:2000,9998',
            'terms.*.semester' => 'required|integer|between:1,3', 'terms.*.startsOn' => 'required|date_format:Y-m-d',
            'terms.*.endsOn' => 'required|date_format:Y-m-d', 'terms.*.earlyCloseOn' => 'required|date_format:Y-m-d',
            'terms.*.faculty' => 'present|array|list', 'terms.*.faculty.*.id' => 'required|string|max:120',
            'terms.*.faculty.*.name' => 'required|string|max:180', 'terms.*.faculty.*.cisc' => 'required|boolean',
            'terms.*.faculty.*.active' => 'required|boolean', 'terms.*.nonTeachingDates' => 'sometimes|array|list',
            'terms.*.nonTeachingDates.*' => 'required|date_format:Y-m-d',
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        DB::transaction(function () use ($horizon, $validator) {
            DB::select('select pg_advisory_xact_lock(2026120109)');
            $horizon->ensureThrough(now());
            foreach ($validator->validated()['terms'] as $item) {
                $this->applyTerm($item);
            }
        });
        $this->info('Approved calendars and faculty were saved.');

        return self::SUCCESS;
    }

    private function applyTerm(array $item): void
    {
        $query = DB::table('scheduling.terms')->where('academic_year_start', $item['year'])->where('semester', $item['semester']);
        $term = $query->lockForUpdate()->first() ?? throw new \InvalidArgumentException('Choose a term in the current planning horizon.');
        if ($term->finalized_at !== null || $item['startsOn'] > $item['earlyCloseOn'] || $item['earlyCloseOn'] > $item['endsOn']) {
            throw new \InvalidArgumentException('The calendar dates are invalid or the term is finalized.');
        }
        $term->starts_on = $item['startsOn'];
        $term->ends_on = $item['endsOn'];
        $dates = array_unique($item['nonTeachingDates'] ?? []);
        foreach ($dates as $date) {
            if (! PlacementConflicts::dateInTerm($date, $term)) {
                throw new \InvalidArgumentException('A non-teaching date lies outside its term.');
            }
        }
        $saved = DB::table('scheduling.drafts')->where('term_id', $term->id)->value('state');
        if ($saved) {
            $state = json_decode($saved, true, flags: JSON_THROW_ON_ERROR);
            foreach ($state['entries'] as $entry) {
                if ($entry['mode'] === 'exam' && ! PlacementConflicts::dateInTerm($entry['date'], $term)) {
                    throw new \InvalidArgumentException('A scheduled assessment would fall outside the revised term.');
                }
            }
            PlacementConflicts::check($state['entries'], array_column($state['suspensions'], 'placementIds', 'date'), $dates);
        }
        $seen = [];
        foreach ($item['faculty'] as $person) {
            $key = ClassCatalog::key($person['name']);
            if ($key === '' || isset($seen[$key]) || isset($seen['id:'.$person['id']])) {
                throw new \InvalidArgumentException('The faculty roster contains a duplicate or empty identity.');
            }
            $seen[$key] = $seen['id:'.$person['id']] = true;
            DB::table('scheduling.term_faculty')->updateOrInsert(['term_id' => $term->id, 'id' => $person['id']], [
                'name' => $person['name'], 'cisc' => (bool) $person['cisc'], 'active' => (bool) $person['active'],
            ]);
        }
        DB::table('scheduling.term_non_teaching_dates')->where('term_id', $term->id)->delete();
        foreach ($dates as $date) {
            DB::table('scheduling.term_non_teaching_dates')->insert(['term_id' => $term->id, 'date' => $date]);
        }
        $query->update(['starts_on' => $item['startsOn'], 'ends_on' => $item['endsOn'], 'early_close_on' => $item['earlyCloseOn'],
            'calendar_confirmed' => true, 'revision' => $term->revision + 1]);
    }
}
