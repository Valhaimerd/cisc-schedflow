<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\PublishTerm;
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
        if ($registrar) {
            $horizon->ensureThrough(now());
        }
        $terms = DB::table('scheduling.terms')->whereBetween('academic_year_start', [$year - 1, $registrar ? $year + 1 : $year])
            ->orderBy('academic_year_start')->orderBy('semester')->get();
        if (! $registrar) {
            $terms = $terms->filter($horizon->isPublic(...));
        }

        return response()->json(['current' => ['year' => $year, 'semester' => $semester],
            'terms' => $terms->map(AcademicHorizon::status(...))->values(), 'registrar' => $registrar]);
    }

    public function versions(Request $request, string $term, AcademicHorizon $horizon): JsonResponse
    {
        abort_unless(config('scheduling.enabled'), 404);
        $row = $horizon->find($term);
        $registrar = RegistrarSessionController::authorized($request);
        $public = $horizon->isPublic($row);
        abort_unless($public || $registrar, 404);

        $result = ['termId' => $term, 'registrar' => $registrar, 'publicAvailable' => $public,
            'releaseId' => $public ? DB::table('scheduling.releases')->where('term_id', $term)->orderByDesc('working_revision')->value('id') : null];
        if ($registrar) {
            $result['editor'] = ['revision' => (int) $row->revision, 'term' => AcademicHorizon::status($row)];
        }

        return response()->json($result);
    }

    public function weekly(Request $request, string $term, AcademicHorizon $horizon): JsonResponse
    {
        abort_unless(config('scheduling.enabled') && $horizon->isPublic($horizon->find($term)), 404);
        $query = $request->validate(['mode' => 'sometimes|in:schedule,exam,all', 'week' => 'sometimes|date_format:Y-m-d']);
        $mode = $query['mode'] ?? 'schedule';
        $week = isset($query['week']) ? CarbonImmutable::parse($query['week']) : null;
        abort_if($week && ($mode !== 'exam' || ! $week->isMonday()), 422, 'Choose an assessment week starting on Monday.');

        $release = DB::table('scheduling.releases')->where('term_id', $term)
            ->orderByDesc('working_revision')->first(['id', 'entries']);
        $rows = $release ? json_decode($release->entries, true, flags: JSON_THROW_ON_ERROR) : [];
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

            $entries[] = PublishTerm::publicMeeting($row);
        }

        return response()->json(['termId' => $term, 'releaseId' => $release?->id, 'entries' => $entries]);
    }
}
