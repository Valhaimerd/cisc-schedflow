<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\DraftRules;
use App\Scheduling\FacultyAccess;
use App\Scheduling\FacultyRequirements;
use App\Scheduling\PlacementConflicts;
use App\Scheduling\PublishTerm;
use App\Scheduling\StandardClassCards;
use App\Scheduling\TermWrites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EditorScheduleController
{
    public function __construct(private ClassCatalog $catalog, private DraftRules $rules, private ClassSetupWrites $setup) {}

    public function show(Request $request, string $term, AcademicHorizon $horizon, StandardClassCards $standard): JsonResponse
    {
        RegistrarSessionController::requireRegistrar($request);
        $row = $horizon->find($term);
        $state = $this->setup->state($row);
        if (StandardClassCards::pending($row, $state)) {
            $standard->provision($term);
            $row = $horizon->find($term);
            $state = $this->setup->state($row);
        }
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $snapshot = $this->snapshot($row, $state);
            $latest = $horizon->find($term);
            if ((int) $row->revision === (int) $latest->revision) {
                $snapshot['term'] = AcademicHorizon::status($latest);

                return response()->json($snapshot);
            }
            $row = $latest;
            $state = $this->setup->state($row);
        }

        abort(503, 'The schedule changed while loading. Try again.');
    }

    public function command(Request $request, string $term, AcademicHorizon $horizon, TermWrites $writes, FacultyRequirements $requirements): JsonResponse
    {
        $registrarId = RegistrarSessionController::requireRegistrar($request);
        $horizon->find($term);
        $input = $request->validate([
            'expectedRevision' => 'required|integer|min:0',
            'action' => 'required|in:schedule,schedule-builder,sections,subject,delete-subject,suspension,lock,external-lock,finalize,clear-unpublished,build-assessment-request',
            'input' => 'present|array',
        ]);

        return response()->json($writes->run($term, (int) $input['expectedRevision'], function (object $row) use ($input, $registrarId, $requirements) {
            $state = $this->setup->state($row);
            $payload = $input['input'];
            switch ($input['action']) {
                case 'build-assessment-request':
                    abort_unless(FacultyAccess::enabled(), 404);
                    $build = Validator::make($payload, ['requestId' => 'required|uuid', 'expectedRequestRevision' => 'required|integer|min:1'])->validate();
                    $state = $requirements->buildAssessment($row, $state, $build['requestId'], (int) $build['expectedRequestRevision'], $registrarId);
                    break;
                case 'clear-unpublished':
                    $reset = Validator::make($payload, ['publishedReleaseId' => 'required|uuid'])->validate();
                    $release = PublishTerm::latestRelease($row->id);
                    abort_if($release?->id !== $reset['publishedReleaseId'], 409, 'The published schedule changed. Review the latest release before clearing edits.');
                    abort_unless(isset($release->draft_checkpoint), 422, 'Publish the schedule before clearing unpublished edits.');
                    $checkpoint = json_decode($release->draft_checkpoint, true, flags: JSON_THROW_ON_ERROR);
                    $state = $this->rules->restore($checkpoint, $state, $this->catalog->forTerm($row, $state['setup']), $row);
                    break;
                case 'schedule-builder':
                    $batch = Validator::make($payload, [
                        'changes' => 'required|array|list|min:1',
                        'changes.*' => 'required|array:action,input',
                        'changes.*.action' => 'required|in:schedule,suspension,lock,external-lock',
                        'changes.*.input' => 'present|array',
                    ])->validate();
                    foreach ($batch['changes'] as $change) {
                        $state = $this->scheduleChange($row, $state, $change['action'], $change['input']);
                    }
                    break;
                case 'sections':
                    $state = $this->setup->sections($row, $state, $payload);
                    break;
                case 'subject':
                case 'delete-subject':
                    $this->setup->subject($row, $state, $payload, $input['action'] === 'delete-subject');
                    break;
                case 'finalize':
                    abort_unless(AcademicHorizon::status($row)['canFinalize'], 422, 'This term is not yet eligible for finalization.');
                    $this->checkLabs($state);
                    $row->finalized_at = now();
                    DB::table('scheduling.terms')->where('id', $row->id)->update(['finalized_at' => $row->finalized_at]);
                    break;
                default:
                    $state = $this->scheduleChange($row, $state, $input['action'], $payload);
                    break;
            }

            DB::table('scheduling.drafts')->updateOrInsert(['term_id' => $row->id], [
                'state' => json_encode($state, JSON_THROW_ON_ERROR), 'updated_at' => now(),
                'updated_by' => $registrarId,
            ]);

            return $this->snapshot($row, $state);
        }));
    }

    private function scheduleChange(object $row, array $state, string $action, array $input): array
    {
        if ($action === 'schedule') {
            return $this->rules->schedule($input, $state, $this->catalog->forTerm($row, $state['setup']), $row);
        }
        if ($action === 'suspension') {
            return $this->suspension($row, $state, $input);
        }

        $lock = Validator::make($input, ['locked' => 'required|boolean'])->validate();
        $state[$action === 'lock' ? 'locked' : 'externalLocked'] = (bool) $lock['locked'];

        return $state;
    }

    private function snapshot(object $row, array $state): array
    {
        return $state + ['term' => AcademicHorizon::status($row), 'revision' => (int) $row->revision,
            'catalog' => $this->catalog->forTerm($row, $state['setup']), 'nonTeachingDates' => $this->nonTeachingDates($row)];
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
        $state['suspensions'] = [];
        foreach (array_filter($dates) as $date => $placements) {
            $state['suspensions'][] = ['date' => $date, 'placementIds' => $placements];
        }

        return $state;
    }

    private function checkLabs(array $state): void
    {
        $placed = [];
        foreach ($state['entries'] as $entry) {
            if ($entry['mode'] === 'schedule') {
                $placed[$entry['cardId']][$entry['part']] = true;
            }
        }
        $incomplete = DraftRules::incompleteClassPackages(array_column($state['cards'], null, 'id'), $placed, labsOnly: true);
        $card = $incomplete[0] ?? null;
        if ($card) {
            abort(422, "Complete the lecture and lab placements for {$card['subject']} ({$card['section']}) before finalizing.");
        }
    }

    private function nonTeachingDates(object $term): array
    {
        return DB::table('scheduling.term_non_teaching_dates')->where('term_id', $term->id)->pluck('date')->all();
    }
}
