<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassCatalog;
use App\Scheduling\DraftRules;
use App\Scheduling\PlacementConflicts;
use App\Scheduling\TermWrites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EditorScheduleController
{
    public function __construct(private ClassCatalog $catalog, private DraftRules $rules) {}

    public function show(Request $request, string $term, AcademicHorizon $horizon): JsonResponse
    {
        $this->authorizeRegistrar($request);
        $row = $horizon->find($term);

        return response()->json($this->snapshot($row, $this->state($row)));
    }

    public function command(Request $request, string $term, AcademicHorizon $horizon, TermWrites $writes): JsonResponse
    {
        $this->authorizeRegistrar($request);
        $horizon->find($term);
        $input = $request->validate([
            'expectedRevision' => 'required|integer|min:0',
            'action' => 'required|in:schedule,sections,subject,delete-subject,suspension,lock,external-lock,finalize',
            'input' => 'present|array',
        ]);

        return response()->json($writes->run($term, (int) $input['expectedRevision'], function (object $row) use ($input, $request) {
            $state = $this->state($row);
            $payload = $input['input'];
            switch ($input['action']) {
                case 'schedule':
                    $state = $this->rules->schedule($payload, $state, $this->catalog->forTerm($row, $state['setup']), $row, $this->nonTeachingDates($row));
                    break;
                case 'sections':
                    $state = $this->sections($row, $state, $payload);
                    break;
                case 'subject':
                case 'delete-subject':
                    $this->subject($row, $state, $payload, $input['action'] === 'delete-subject');
                    break;
                case 'suspension':
                    $state = $this->suspension($row, $state, $payload);
                    break;
                case 'lock':
                case 'external-lock':
                    $lock = Validator::make($payload, ['locked' => 'required|boolean'])->validate();
                    $state[$input['action'] === 'lock' ? 'locked' : 'externalLocked'] = (bool) $lock['locked'];
                    break;
                case 'finalize':
                    abort_unless(AcademicHorizon::status($row)['canFinalize'], 422, 'This term is not yet eligible for finalization.');
                    $this->checkLabs($state);
                    $row->finalized_at = now();
                    DB::table('scheduling.terms')->where('id', $row->id)->update(['finalized_at' => $row->finalized_at]);
                    break;
            }

            DB::table('scheduling.drafts')->updateOrInsert(['term_id' => $row->id], [
                'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now(),
                'updated_by' => $request->session()->get('schedule_registrar.id'),
            ]);

            return $this->snapshot($row, $state);
        }));
    }

    private function authorizeRegistrar(Request $request): void
    {
        abort_unless(config('scheduling.enabled'), 404);
        abort_unless(RegistrarSessionController::authorized($request), 401, 'Sign in with the registrar account.');
    }

    private function state(object $row): array
    {
        $saved = DB::table('scheduling.drafts')->where('term_id', $row->id)->value('state');

        return $saved ? json_decode($saved, true, flags: JSON_THROW_ON_ERROR) : [
            'setup' => $this->catalog->defaults(), 'cards' => [], 'entries' => [], 'suspensions' => [],
            'locked' => false, 'externalLocked' => false,
        ];
    }

    private function snapshot(object $row, array $state): array
    {
        return $state + ['term' => AcademicHorizon::status($row), 'revision' => (int) $row->revision,
            'catalog' => $this->catalog->forTerm($row, $state['setup']), 'nonTeachingDates' => $this->nonTeachingDates($row)];
    }

    private function sections(object $term, array $state, array $input): array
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
        $state['setup'] = array_replace($state['setup'], $setup);
        $sections = array_column($this->catalog->forTerm($term, $state['setup'])['sections'], null, 'id');
        foreach (['cards', 'entries'] as $collection) {
            foreach ($state[$collection] as &$item) {
                $id = $item['sectionId'] ?? null;
                abort_if($id && ! str_starts_with($id, 'manual-section:') && ! isset($sections[$id]), 422, 'A built card or placement still uses this section.');
                if ($id && isset($sections[$id]) && empty($item['lab'])) {
                    $item['students'] = $sections[$id]['students'];
                }
            }
            unset($item);
        }

        return $state;
    }

    private function subject(object $term, array $state, array $input, bool $delete): void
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
            $later = DB::table('scheduling.drafts as draft')->join('scheduling.terms as term', 'term.id', '=', 'draft.term_id')
                ->whereRaw('term.academic_year_start * 3 + term.semester >= ?', [ClassCatalog::order($term)])->pluck('draft.state');
            foreach ($later as $json) {
                foreach (json_decode($json, true, flags: JSON_THROW_ON_ERROR)['cards'] as $card) {
                    abort_if(($card['subjectId'] ?? null) === $id, 422, 'A card still uses this subject in this or a later term.');
                }
            }
        } else {
            foreach ($known as $other) {
                abort_if($other['id'] !== $id && str_replace(' ', '', ClassCatalog::key($other['code'])) === str_replace(' ', '', ClassCatalog::key($subject['code'])), 422, 'That subject code already exists.');
            }
            $subject = array_replace($current ?? ['id' => $id, 'kind' => 'subject', 'programs' => [], 'custom' => true], $subject);
            if (! empty($subject['custom'])) {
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

    private function suspension(object $term, array $state, array $input): array
    {
        abort_if($state['locked'], 422, 'Unlock the schedule before changing suspensions.');
        $input = Validator::make($input, ['date' => 'required|date_format:Y-m-d', 'placementId' => 'required|string|max:190', 'suspend' => 'required|boolean'])->validate();
        $entry = array_column($state['entries'], null, 'id')[$input['placementId']] ?? null;
        abort_unless($entry && $entry['mode'] === 'schedule' && PlacementConflicts::dateInTerm($input['date'], $term, $entry['day']), 422, 'Choose a class meeting on a date in this term.');
        $card = array_column($state['cards'], null, 'id')[$entry['cardId']];
        abort_if($state['externalLocked'] && $this->rules->external($card, $this->catalog->forTerm($term, $state['setup'])), 422, 'Unlock the affected class first.');
        $dates = array_column($state['suspensions'], 'placementIds', 'date');
        $list = $dates[$input['date']] ?? [];
        $list = $input['suspend'] ? array_unique([...$list, $entry['id']]) : array_diff($list, [$entry['id']]);
        $dates[$input['date']] = array_values($list);
        PlacementConflicts::check($state['entries'], $dates, $this->nonTeachingDates($term));
        $state['suspensions'] = [];
        foreach (array_filter($dates) as $date => $placements) {
            $state['suspensions'][] = ['date' => $date, 'placementIds' => $placements];
        }

        return $state;
    }

    private function checkLabs(array $state): void
    {
        $placed = array_count_values(array_column($state['entries'], 'cardId'));
        foreach ($state['cards'] as $card) {
            abort_if(! empty($card['lab']) && ($placed[$card['id']] ?? 0) !== count($card['parts']), 422, 'Place every required lab before finalizing.');
        }
    }

    private function nonTeachingDates(object $term): array
    {
        return DB::table('scheduling.term_non_teaching_dates')->where('term_id', $term->id)->pluck('date')->all();
    }
}
