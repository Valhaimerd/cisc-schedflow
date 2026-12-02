<?php

namespace App\Scheduling;

use App\Scheduling\Tuki\Proposals;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class TransferTimetable
{
    public function __construct(private ClassCatalog $catalog) {}

    public function read(object $term, array $query, bool $registrar, ?object $faculty, ?object $proposal = null): array
    {
        $source = $query['source'] ?? 'published';
        $scope = $query['scope'] ?? 'venue';
        $keys = $query['keys'] ?? [];
        $mode = $query['mode'] ?? 'schedule';
        $format = $query['format'] ?? 'preview';
        $week = isset($query['week']) ? CarbonImmutable::parse($query['week']) : null;
        abort_if(! $registrar && ($source !== 'published' || $scope === 'all' || $mode === 'all'
            || count($keys) > 1 || ! in_array($format, ['preview', 'options'], true)), 403);
        abort_if($scope === 'faculty' && ! $faculty && ! $registrar, 403);
        abort_if($source === 'pending' && $proposal === null, 404);
        abort_if($proposal && (int) $proposal->base_revision !== (int) $term->revision, 409, 'The saved draft changed. Refresh the pending Tuki review before exporting.');
        [$year] = AcademicHorizon::current(now());
        $withinHorizon = $term->academic_year_start >= $year - 1 && $term->academic_year_start <= $year + 1;
        abort_unless($withinHorizon, 404);
        $columns = ['id', 'entries', 'published_at'];
        if ($faculty || ($registrar && FacultyAccess::enabled())) {
            $columns[] = 'faculty_meetings';
        }
        if ($registrar && $format === 'ics') {
            $columns[] = 'draft_checkpoint';
        } else {
            $columns[] = 'draft_checkpoint->calendar->startsOn as approved_start';
            $columns[] = 'draft_checkpoint->calendar->endsOn as approved_end';
        }
        $release = $source === 'published' ? PublishTerm::latestRelease($term->id, $columns) : null;
        abort_unless($registrar || (new AcademicHorizon)->isPublic($term) || ($faculty && $release), 404);
        $version = match ($source) {
            'pending' => Proposals::versionToken($proposal),
            'draft' => (string) $term->revision,
            default => $release?->id,
        };
        abort_if(isset($query['version']) && $query['version'] !== $version, 409, 'The timetable changed. Refresh the preview before downloading.');
        $context = $source === 'published' ? $this->released($release, $registrar || $faculty !== null) : $this->draft($term, $proposal);
        $calendar = $context['calendar'] ?? [];
        $starts = $calendar['startsOn'] ?? $release->approved_start ?? $term->starts_on;
        $ends = $calendar['endsOn'] ?? $release->approved_end ?? $term->ends_on;
        abort_if($week && ($mode === 'schedule' || ! $week->isMonday() || $week->toDateString() > $ends
            || $week->addDays(6)->toDateString() < $starts), 422, 'Choose an assessment week in this semester.');

        $entries = [];
        $rooms = $this->catalog->rooms();
        foreach ($context['entries'] as $entry) {
            if ($entry['mode'] === 'exam') {
                $date = $entry['date'] ?? '';
                $weekday = PlacementConflicts::weekdayForDate($date);
                if ($weekday === null || $date < $starts || $date > $ends) {
                    continue;
                }
                $entry['day'] = $weekday;
            }
            $entry['roomLabel'] ??= $rooms[$entry['roomId']] ?? $entry['roomId'];
            $entries[] = $entry;
        }
        $directory = $this->directory($entries, $rooms);
        if ($faculty) {
            $directory['faculty'][$faculty->faculty_id] ??= 'My schedule';
        }
        $options = [];
        foreach ($directory as $category => $labels) {
            natcasesort($labels);
            $options[$category] = [];
            foreach ($labels as $key => $label) {
                $options[$category][] = ['key' => (string) $key, 'label' => $label];
            }
        }
        $visible = array_filter($entries, static function ($entry) use ($mode, $week) {
            if ($mode !== 'all' && $mode !== $entry['mode']) {
                return false;
            }

            return $entry['mode'] !== 'exam' || ! $week
                || ($entry['date'] >= $week->toDateString() && $entry['date'] <= $week->addDays(6)->toDateString());
        });
        if ($scope === 'all') {
            $scope = 'venue';
            $keys = array_unique(array_column($visible, 'roomId'));
        }
        $groups = [];
        $selected = [];
        if ($format !== 'options' && $version !== null) {
            foreach ($keys as $key) {
                abort_unless(isset($directory[$scope][$key]), 422, 'Choose a resource available in this timetable.');
                $items = [];
                foreach ($visible as $entry) {
                    if ($this->matches($entry, $scope, $key)) {
                        $items[] = $entry;
                        $selected[$entry['id']] = $entry;
                    }
                }
                usort($items, static fn ($a, $b) => [$a['date'] ?? '', $a['day'], $a['start'], $a['id']]
                    <=> [$b['date'] ?? '', $b['day'], $b['start'], $b['id']]);
                $groups[] = ['key' => $key, 'label' => $directory[$scope][$key], 'entries' => $items];
            }
        }
        $status = AcademicHorizon::status($term);
        $preview = ['term' => array_replace($status, ['startsOn' => $starts, 'endsOn' => $ends]), 'source' => $source,
            'version' => $version, 'publishedAt' => $release?->published_at, 'mode' => $mode, 'week' => $query['week'] ?? null,
            'options' => $options, 'groups' => $groups, 'entryCount' => count($selected)];
        if ($proposal) {
            $preview['proposalVersion'] = (int) $proposal->version;
        }
        if ($format === 'ics') {
            $dates = $calendar['nonTeachingDates'] ?? DB::table('scheduling.term_non_teaching_dates')->where('term_id', $term->id)->pluck('date')->all();

            return [$preview, array_values($selected), $dates, $context['suspensions']];
        }

        return [$preview, array_values($selected), [], []];
    }

    private function draft(object $term, ?object $proposal): array
    {
        $raw = $proposal?->candidate ?? DB::table('scheduling.drafts')->where('term_id', $term->id)->value('state');
        $draft = $raw ? json_decode($raw, true, flags: JSON_THROW_ON_ERROR) : [];
        $entries = $draft['entries'] ?? [];
        $people = DB::table('scheduling.term_faculty')->where('term_id', $term->id)->get(['id', 'name']);
        $byName = $people->groupBy(fn ($person) => ClassCatalog::key($person->name));
        foreach ($entries as &$entry) {
            foreach (['instructor', 'proctor'] as $role) {
                $name = $entry[$role] ?? '';
                if ($name === '') {
                    continue;
                }
                $matches = $byName->get(ClassCatalog::key($name));
                $entry[$role.'Id'] = $matches?->count() === 1 ? $matches->first()->id : 'name:'.$name;
            }
        }
        unset($entry);

        return ['entries' => $entries, 'suspensions' => $draft['suspensions'] ?? []];
    }

    private function released(?object $release, bool $includeFaculty): array
    {
        $entries = $release ? json_decode($release->entries, true, flags: JSON_THROW_ON_ERROR) : [];
        $identities = $includeFaculty ? FacultyRelease::identities($release) : [];
        $checkpoint = isset($release->draft_checkpoint) ? json_decode($release->draft_checkpoint, true, flags: JSON_THROW_ON_ERROR) : [];
        foreach ($entries as &$entry) {
            $entry = PublishTerm::publicMeeting($entry);
            foreach (['instructor', 'proctor'] as $role) {
                if (isset($identities[$entry['id']][$role])) {
                    $person = $identities[$entry['id']][$role];
                    $entry[$role.'Id'] = $person['id'];
                    $entry[$role] = $person['name'];
                }
            }
        }
        unset($entry);

        return ['entries' => $entries, 'calendar' => $checkpoint['calendar'] ?? [], 'suspensions' => $checkpoint['suspensions'] ?? []];
    }

    private function directory(array $entries, array $rooms): array
    {
        $directory = ['venue' => $rooms, 'section' => [], 'faculty' => []];
        foreach ($entries as $row) {
            $directory['venue'][$row['roomId']] = $row['roomLabel'];
            foreach (array_filter([$row['section'] ?? '', $row['lab']['baseSection'] ?? '']) as $section) {
                $directory['section'][$section] = $section;
            }
            foreach (['instructor', 'proctor'] as $role) {
                if (isset($row[$role.'Id'], $row[$role])) {
                    $directory['faculty'][$row[$role.'Id']] = $row[$role];
                }
            }
        }

        return $directory;
    }

    private function matches(array $entry, string $scope, string $key): bool
    {
        return match ($scope) {
            'venue' => $entry['roomId'] === $key,
            'section' => in_array($key, [$entry['section'] ?? null, $entry['lab']['baseSection'] ?? null], true),
            'faculty' => in_array($key, [$entry['instructorId'] ?? null, $entry['proctorId'] ?? null], true),
        };
    }
}
