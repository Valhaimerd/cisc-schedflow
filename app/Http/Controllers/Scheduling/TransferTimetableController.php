<?php

namespace App\Http\Controllers\Scheduling;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\FacultyAccess;
use App\Scheduling\TransferFiles;
use App\Scheduling\TransferTimetable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TransferTimetableController
{
    public function __invoke(Request $request, string $term, AcademicHorizon $horizon, TransferTimetable $timetable): Response
    {
        abort_unless(config('scheduling.enabled'), 404);
        $query = $request->validate([
            'mode' => 'sometimes|in:schedule,exam,all', 'source' => 'sometimes|in:published,draft',
            'scope' => 'sometimes|in:venue,section,faculty,all', 'keys' => 'sometimes|array|list|max:200',
            'keys.*' => 'required|string|max:255|distinct', 'week' => 'sometimes|date_format:Y-m-d',
            'format' => 'sometimes|in:preview,options,csv,xlsx,ics', 'version' => 'sometimes|string|max:64',
        ]);
        $row = $horizon->find($term);
        $registrar = RegistrarSessionController::authorized($request);
        $faculty = FacultyAccess::actor($request);
        $draft = ($query['source'] ?? 'published') === 'draft';
        if ($draft) {
            abort_unless($registrar, 403);
        }
        [$preview, $entries, $dates, $suspensions] = DB::transaction(function () use ($row, $timetable, $query, $registrar, $faculty, $draft) {
            $snapshot = $draft ? DB::table('scheduling.terms')->where('id', $row->id)->sharedLock()->firstOrFail() : $row;

            return $timetable->read($snapshot, $query, $registrar, $faculty);
        });
        $format = $query['format'] ?? 'preview';
        if (in_array($format, ['preview', 'options'], true)) {
            return response()->json($preview)->header('Cache-Control', 'private, no-store');
        }
        abort_if($preview['version'] === null, 422, 'No published timetable yet.');
        abort_if(empty($query['keys']) && ($query['scope'] ?? 'venue') !== 'all', 422, 'Choose a timetable to download.');
        $stamp = $preview['source'].'-'.$preview['version'];
        $name = "SchedFlow-{$row->academic_year_start}-S{$row->semester}-{$preview['mode']}-$stamp";
        $files = app(TransferFiles::class);
        if ($format === 'ics') {
            $response = $files->downloadCalendar($entries, $preview['term']['startsOn'], $preview['term']['endsOn'], $dates, $name, $suspensions, $row->id);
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
        $types = $preview['mode'] === 'all' ? ['schedule', 'exam'] : [$preview['mode']];
        foreach ($types as $type) {
            $name = $format === 'csv' ? 'Timetable' : ($type === 'exam' ? 'Reserved Schedule' : 'Class Schedule');
            $tables[$name] ??= ['columns' => $columns, 'rows' => []];
            foreach ($entries as $entry) {
                if ($entry['mode'] !== $type) {
                    continue;
                }
                $tables[$name]['rows'][] = array_combine($columns, [
                    $year.'–'.($year + 1), $semester, $preview['source'].' '.$preview['version'],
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
