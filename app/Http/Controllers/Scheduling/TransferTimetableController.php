<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\FacultyAccess;
use App\Scheduling\TransferFiles;
use App\Scheduling\TransferTimetable;
use App\Scheduling\Tuki\Proposals;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TransferTimetableController
{
    public function __invoke(Request $request, string $term, AcademicHorizon $horizon, TransferTimetable $timetable): Response
    {
        abort_unless(config('scheduling.enabled'), 404);
        $query = $request->validate([
            'mode' => 'sometimes|in:schedule,exam,all', 'source' => 'sometimes|in:published,draft,pending',
            'scope' => 'sometimes|in:venue,section,faculty,all', 'keys' => 'sometimes|array|list|max:200',
            'keys.*' => 'required|string|max:255|distinct', 'week' => 'sometimes|date_format:Y-m-d',
            'format' => 'sometimes|in:preview,options,csv,xlsx,ics', 'version' => 'sometimes|string|max:64',
        ]);
        $row = $horizon->find($term);
        $registrar = RegistrarSessionController::authorized($request);
        $faculty = FacultyAccess::actor($request);
        $source = $query['source'] ?? 'published';
        abort_if($source !== 'published' && ! $registrar, 403);
        $owner = $source !== 'published' ? RegistrarSessionController::requireRegistrar($request) : null;
        [$preview, $entries, $dates, $suspensions] = DB::transaction(function () use ($row, $timetable, $query, $registrar, $faculty, $owner, $source) {
            $snapshot = $owner === null ? $row : DB::table('scheduling.terms')->where('id', $row->id)->sharedLock()->firstOrFail();
            $proposal = $source === 'pending'
                ? (app(Proposals::class)->pending($owner, $row->id) ?? abort(404, 'This term has no pending Tuki proposal.'))
                : null;

            return $timetable->read($snapshot, $query, $registrar, $faculty, $proposal);
        });
        $format = $query['format'] ?? 'preview';
        if (in_array($format, ['preview', 'options'], true)) {
            return response()->json($preview)->header('Cache-Control', 'private, no-store');
        }
        abort_if($preview['version'] === null, 422, 'No published timetable yet.');
        abort_if(empty($query['keys']) && ($query['scope'] ?? 'venue') !== 'all', 422, 'Choose a timetable to download.');
        $stamp = $source === 'pending' ? 'pending-tuki-review-v'.$preview['proposalVersion'] : $source.'-'.$preview['version'];
        $name = "SchedFlow-{$row->academic_year_start}-S{$row->semester}-{$preview['mode']}-$stamp";
        $files = app(TransferFiles::class);
        if ($format === 'ics') {
            $reviewLabel = $source === 'pending' ? 'Pending Tuki review · version '.$preview['proposalVersion'] : null;
            $response = $files->downloadCalendar($entries, $preview['term']['startsOn'], $preview['term']['endsOn'], $dates, $name, $suspensions,
                $row->id, $reviewLabel, $reviewLabel !== null ? $preview['version'] : null);
        } else {
            $response = $files->downloadTables($this->tables($preview, $entries, $format), $format, $name);
        }
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function tables(array $preview, array $entries, string $format): array
    {
        $columns = ['Academic year', 'Semester', 'Version', 'Schedule', 'Weekday', 'Date', 'Start', 'End', 'Room or venue',
            'Section', 'Subject code', 'Subject', 'Instructor', 'Proctor'];
        $tables = [];
        $semester = $preview['term']['semester'];
        $year = $preview['term']['year'];
        $version = $preview['source'] === 'pending' ? 'Pending Tuki review · version '.$preview['proposalVersion'] : $preview['source'].' '.$preview['version'];
        $types = $preview['mode'] === 'all' ? ['schedule', 'exam'] : [$preview['mode']];
        foreach ($types as $type) {
            $name = $format === 'csv' ? 'Timetable' : ($type === 'exam' ? 'Reserved Schedule' : 'Class Schedule');
            $tables[$name] ??= ['columns' => $columns, 'rows' => []];
            foreach ($entries as $entry) {
                if ($entry['mode'] !== $type) {
                    continue;
                }
                $tables[$name]['rows'][] = array_combine($columns, [
                    $year.'–'.($year + 1), $semester, $version,
                    $type === 'exam' ? 'Reserved Schedule' : 'Class Schedule',
                    ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$entry['day']],
                    $entry['date'] ?? '', $this->clock($entry['start']), $this->clock($entry['end']),
                    $entry['roomLabel'] ?? $entry['roomId'], $entry['section'], $entry['label'] ?? '', $entry['subject'],
                    $entry['instructor'] ?? '', $entry['proctor'] ?? '',
                ]);
            }
        }

        return $tables;
    }

    private function clock(float $hour): string
    {
        $minutes = (int) round($hour * 60);

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
