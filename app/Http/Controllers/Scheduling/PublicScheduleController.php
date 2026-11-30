<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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

    public function weekly(Request $request, string $term, AcademicHorizon $horizon): JsonResponse
    {
        abort_unless(config('scheduling.enabled') && $horizon->isPublic($horizon->find($term)), 404);
        $query = $request->validate(['mode' => 'sometimes|in:schedule,exam', 'week' => 'sometimes|date_format:Y-m-d']);
        $mode = $query['mode'] ?? 'schedule';
        $week = isset($query['week']) ? CarbonImmutable::parse($query['week']) : null;
        abort_if($week && ($mode !== 'exam' || ! $week->isMonday()), 422, 'Choose an assessment week starting on Monday.');

        $release = DB::table('scheduling.releases')->where('term_id', $term)
            ->orderByDesc('published_at')->orderByDesc('id')->first();
        $rows = $release ? json_decode($release->entries, true, flags: JSON_THROW_ON_ERROR) : [];
        $entries = [];

        foreach ($rows as $row) {
            if (($row['mode'] ?? null) !== $mode || ($mode === 'exam' && empty($row['date']))) {
                continue;
            }
            if ($week && ($row['date'] < $week->toDateString() || $row['date'] > $week->addDays(6)->toDateString())) {
                continue;
            }

            $public = Arr::only($row, ['id', 'mode', 'roomId', 'roomLabel', 'subject', 'label', 'section', 'day', 'start', 'end', 'date', 'assessmentType']);
            if (! empty($row['lab']['baseSection'])) {
                $public['lab'] = ['baseSection' => $row['lab']['baseSection']];
            }
            $entries[] = $public;
        }

        return response()->json(['termId' => $term, 'releaseId' => $release?->id, 'entries' => $entries]);
    }
}
