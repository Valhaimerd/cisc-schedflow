<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\FacultyAccess;
use App\Scheduling\FacultyRelease;
use App\Scheduling\PublishTerm;
use App\Scheduling\Tuki\Proposals;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicScheduleController
{
    public function terms(Request $request, AcademicHorizon $horizon): JsonResponse
    {
        abort_unless(config('scheduling.enabled'), 404);
        [$year, $semester] = AcademicHorizon::current(now());
        $registrar = RegistrarSessionController::authorized($request);
        $faculty = FacultyAccess::actor($request);
        if ($registrar) {
            $horizon->ensureThrough(now());
        }
        $terms = DB::table('scheduling.terms')->whereBetween('academic_year_start', [$year - 1, ($registrar || $faculty) ? $year + 1 : $year])
            ->orderBy('academic_year_start')->orderBy('semester')->get();
        $planning = [];
        if (! $registrar) {
            $released = $faculty ? DB::table('scheduling.releases')->whereIn('term_id', $terms->pluck('id'))->distinct()->pluck('term_id')->flip() : collect();
            $viewable = $terms->filter(fn (object $term) => $horizon->isPublic($term) || $released->has($term->id));
            if ($faculty) {
                $memberships = DB::table('scheduling.term_faculty')->where(['id' => $faculty->faculty_id, 'active' => true, 'cisc' => true])
                    ->whereIn('term_id', $terms->pluck('id'))->pluck('term_id')->flip();
                $planning = $terms->filter(fn (object $term) => $term->faculty_planning_open && $memberships->has($term->id)
                    && ! AcademicHorizon::status($term)['closed'])->map(AcademicHorizon::status(...))->values();
            }
            $terms = $viewable;
        }

        return response()->json(['current' => ['year' => $year, 'semester' => $semester],
            'terms' => $terms->map(AcademicHorizon::status(...))->values(), 'registrar' => $registrar,
            'faculty' => FacultyAccess::publicActor($faculty), 'planningTerms' => $planning, 'facultyEnabled' => FacultyAccess::enabled()]);
    }

    public function versions(Request $request, string $term, AcademicHorizon $horizon): JsonResponse
    {
        abort_unless(config('scheduling.enabled'), 404);
        $row = $horizon->find($term);
        $registrar = RegistrarSessionController::authorized($request);
        $faculty = FacultyAccess::actor($request);
        $releaseId = DB::table('scheduling.releases')->where('term_id', $term)->orderByDesc('working_revision')->value('id');
        $public = $horizon->isPublic($row) || (FacultyAccess::enabled() && $registrar)
            || ($faculty && $releaseId && $this->withinFacultyHorizon($row));
        abort_unless($public || $registrar, 404);

        $result = ['termId' => $term, 'registrar' => $registrar, 'publicAvailable' => $public,
            'releaseId' => $public || (FacultyAccess::enabled() && $registrar) ? $releaseId : null,
            'faculty' => FacultyAccess::publicActor($faculty)];
        if ($registrar) {
            $result['editor'] = ['revision' => (int) $row->revision, 'term' => AcademicHorizon::status($row)];
            $proposals = app(Proposals::class);
            $pending = $proposals->pending(RegistrarSessionController::requireRegistrar($request), $term);
            if ($pending) {
                $result['editor']['proposal'] = $proposals->context($pending);
            }
        }

        return response()->json($result);
    }

    public function weekly(Request $request, string $term, AcademicHorizon $horizon): JsonResponse
    {
        abort_unless(config('scheduling.enabled'), 404);
        $row = $horizon->find($term);
        $faculty = FacultyAccess::actor($request);
        $registrar = FacultyAccess::enabled() && RegistrarSessionController::authorized($request);
        $release = PublishTerm::latestRelease($term);
        abort_unless($horizon->isPublic($row) || $registrar || ($faculty && $release && $this->withinFacultyHorizon($row)), 404);
        $query = $request->validate(['mode' => 'sometimes|in:schedule,exam,all', 'week' => 'sometimes|date_format:Y-m-d']);
        $mode = $query['mode'] ?? 'schedule';
        $week = isset($query['week']) ? CarbonImmutable::parse($query['week']) : null;
        abort_if($week && ($mode !== 'exam' || ! $week->isMonday()), 422, 'Choose an assessment week starting on Monday.');

        $rows = $release ? json_decode($release->entries, true, flags: JSON_THROW_ON_ERROR) : [];
        $identities = $faculty ? FacultyRelease::identities($release) : [];
        $entries = [];

        foreach ($rows as $row) {
            $rowMode = $row['mode'] ?? null;
            if (! in_array($rowMode, ['schedule', 'exam'], true) || ($mode !== 'all' && $rowMode !== $mode)
                || ($rowMode === 'exam' && empty($row['date']))) {
                continue;
            }
            if ($week && ($row['date'] < $week->toDateString() || $row['date'] > $week->addDays(6)->toDateString())) {
                continue;
            }

            $entry = PublishTerm::publicMeeting($row);
            foreach (['instructor', 'proctor'] as $role) {
                if (isset($identities[$row['id']][$role])) {
                    $entry[$role.'Id'] = $identities[$row['id']][$role]['id'];
                    $entry[$role] = $identities[$row['id']][$role]['name'];
                }
            }
            $entries[] = $entry;
        }

        return response()->json(['termId' => $term, 'releaseId' => $release?->id, 'entries' => $entries]);
    }

    private function withinFacultyHorizon(object $term): bool
    {
        [$year] = AcademicHorizon::current(now());

        return $term->academic_year_start >= $year - 1 && $term->academic_year_start <= $year + 1;
    }
}
