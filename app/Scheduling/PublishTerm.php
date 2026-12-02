<?php

namespace App\Scheduling;

use App\Scheduling\Tuki\Proposals;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PublishTerm
{
    public function __construct(private TermWrites $writes) {}

    public function review(string $termId, ?string $registrarId = null, string $source = 'draft'): array
    {
        $snapshots = $this->inspectVersions($termId, $registrarId);

        return $snapshots[$source] ?? abort(404, 'This term has no pending Tuki proposal.');
    }

    public function inspectVersions(string $termId, ?string $owner): array
    {
        return $this->writes->locked($termId, function (object $term) use ($owner) {
            $proposals = app(Proposals::class);
            $pending = $owner === null ? null : $proposals->pending($owner, $term->id);
            $draft = $this->draft($term);
            $published = self::latestRelease($term->id);
            $checkpoint = isset($published->draft_checkpoint) ? json_decode($published->draft_checkpoint, true, flags: JSON_THROW_ON_ERROR) : null;
            $publicEntries = $published ? json_decode($published->entries, true, flags: JSON_THROW_ON_ERROR) : [];
            $release = $published ? ['id' => $published->id, 'revision' => (int) $published->working_revision] : null;
            $compare = function (array $state, string $source) use ($term, $pending, $checkpoint, $publicEntries, $release) {
                $candidate = $this->candidate($term, $state);
                if ($pending !== null) {
                    array_unshift($candidate['blockers'], 'Approve or decline the pending Tuki proposal before publishing.');
                }

                return $candidate + [
                    'source' => $source,
                    'proposal' => $pending ? ['id' => $pending->id, 'version' => (int) $pending->version] : null,
                    'published' => $release,
                    'changes' => $this->changes($publicEntries, $candidate['entries']),
                    'canClearEdits' => $pending === null && $checkpoint !== null && ! AcademicHorizon::status($term)['closed'],
                    'hasScheduleEdits' => $checkpoint !== null && $this->comparableSchedule($checkpoint) != $this->comparableSchedule($state),
                ];
            };

            return [
                'draft' => $compare($draft, 'draft'),
                'pending' => $pending ? $compare(Proposals::decode($pending->candidate), 'pending') : null,
            ];
        });
    }

    public function publish(string $termId, int $revision, string $registrarId): array
    {
        return $this->writes->locked($termId, function (object $term) use ($revision, $registrarId) {
            app(Proposals::class)->guard($registrarId, $term->id);
            abort_if((int) $term->revision !== $revision, 409, 'This term changed after review. Review the latest revision before publishing.');
            $existing = DB::table('scheduling.releases')->where(['term_id' => $term->id, 'working_revision' => $revision])->value('id');
            if ($existing !== null) {
                return ['termId' => $term->id, 'revision' => $revision, 'releaseId' => $existing, 'created' => false];
            }

            $draft = $this->draft($term);
            $candidate = $this->candidate($term, $draft);
            abort_if($candidate['blockers'] !== [], 422, $candidate['blockers'][0] ?? 'Review the release blockers.');
            $id = (string) Str::uuid();
            $faculty = FacultyAccess::enabled() ? ['faculty_meetings' => json_encode((object) FacultyRelease::meetings(
                $draft, $candidate['entries'], DB::table('scheduling.term_faculty')->where(['term_id' => $term->id, 'active' => true])->get(['id', 'name'])
            ), JSON_THROW_ON_ERROR)] : [];
            DB::table('scheduling.releases')->insert([
                'id' => $id, 'term_id' => $term->id, 'working_revision' => $revision, 'published_by' => $registrarId,
                'published_at' => now(), 'entries' => json_encode($candidate['entries'], JSON_THROW_ON_ERROR),
                'draft_checkpoint' => json_encode($this->scheduleState($draft) + ['calendar' => [
                    'startsOn' => $term->starts_on, 'endsOn' => $term->ends_on,
                    'nonTeachingDates' => DB::table('scheduling.term_non_teaching_dates')->where('term_id', $term->id)->orderBy('date')->pluck('date')->all(),
                ]], JSON_THROW_ON_ERROR),
            ] + $faculty);

            return ['termId' => $term->id, 'revision' => $revision, 'releaseId' => $id, 'created' => true];
        });
    }

    public static function latestRelease(string $termId, array $columns = ['*']): ?object
    {
        return DB::table('scheduling.releases')->where('term_id', $termId)->orderByDesc('working_revision')->first($columns);
    }

    private function draft(object $term): array
    {
        $saved = DB::table('scheduling.drafts')->where('term_id', $term->id)->value('state');

        return $saved ? json_decode($saved, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    private function scheduleState(array $draft): array
    {
        return [
            'cards' => array_values(array_filter($draft['cards'] ?? [], fn ($card) => empty($card['standardTemplate']))),
            'entries' => $draft['entries'] ?? [], 'suspensions' => $draft['suspensions'] ?? [],
        ];
    }

    private function comparableSchedule(array $draft): array
    {
        $schedule = $this->scheduleState($draft);
        // Section headcounts are Class Builder settings and survive clearing schedule edits.
        foreach (['cards', 'entries'] as $collection) {
            $schedule[$collection] = array_map(fn (array $item) => Arr::except($item, ['students']), array_column($schedule[$collection], null, 'id'));
        }

        return $schedule;
    }

    private function changes(array $published, array $candidate): array
    {
        $before = array_column(array_map(self::publicMeeting(...), $published), null, 'id');
        $after = array_column($candidate, null, 'id');
        $changes = [];
        foreach ($after + $before as $id => $entry) {
            if (($before[$id] ?? null) != ($after[$id] ?? null)) {
                $changes[] = ['before' => $before[$id] ?? null, 'after' => $after[$id] ?? null];
            }
        }

        return $changes;
    }

    public static function publicMeeting(array $row): array
    {
        $public = Arr::only($row, ['id', 'mode', 'roomId', 'roomLabel', 'subject', 'label', 'section', 'day', 'start', 'end', 'date', 'assessmentType']);
        if (! empty($row['lab']['baseSection'])) {
            $public['lab'] = ['baseSection' => $row['lab']['baseSection']];
        }

        return $public;
    }

    private function candidate(object $term, array $draft): array
    {
        $cards = array_column($draft['cards'] ?? [], null, 'id');
        $entries = $draft['entries'] ?? [];
        $blockers = $term->calendar_confirmed ? [] : ['Confirm the term calendar before publishing.'];
        $placed = [];
        $public = [];
        $validEntries = [];
        foreach ($entries as $entry) {
            $card = $cards[$entry['cardId']] ?? null;
            if (! $card || ! $this->validMeeting($entry, $card, $term) || isset($placed[$card['id']][$entry['part']])) {
                $blockers[] = 'Check the placement for '.($entry['subject'] ?: 'a scheduled meeting').'.';

                continue;
            }
            $placed[$card['id']][$entry['part']] = true;
            $validEntries[] = $entry;
            $public[] = self::publicMeeting($entry);
        }

        $unplaced = count(array_filter(array_diff_key($cards, $placed), fn ($card) => empty($card['standardTemplate'])));
        foreach (DraftRules::incompleteClassPackages($cards, $placed) as $card) {
            $blockers[] = 'Place all parts of '.$card['subject'].' for '.$card['section'].', including any required labs.';
        }

        $people = DB::table('scheduling.term_faculty')->where(['term_id' => $term->id, 'active' => true])->get(['name', 'cisc']);
        $instructors = $people->pluck('name')->all();
        $cisc = $people->where('cisc', true)->pluck('name')->map(ClassCatalog::key(...))->all();
        foreach ($cards as $card) {
            if ($card['mode'] !== 'exam' || ! isset($placed[$card['id']])) {
                continue;
            }
            if (! AssessmentCatalog::source($card, $cards, $validEntries, $instructors)) {
                $blockers[] = $card['subject'].' for '.$card['section'].' needs a fully placed class and an active instructor.';
            }
            if (! empty($card['proctor']) && empty($card['examVenue']) && ! in_array(ClassCatalog::key($card['proctor']), $cisc, true)) {
                $blockers[] = $card['subject'].' for '.$card['section'].' needs an active CISC proctor or an unassigned proctor.';
            }
        }

        try {
            PlacementConflicts::check($validEntries);
        } catch (HttpException $error) {
            if ($error->getStatusCode() !== 422) {
                throw $error;
            }
            $blockers[] = $error->getMessage();
        }

        return ['termId' => $term->id, 'revision' => (int) $term->revision, 'entries' => $public,
            'unplacedCards' => $unplaced, 'blockers' => array_values(array_unique($blockers))];
    }

    private function validMeeting(array $entry, array $card, object $term): bool
    {
        return $entry['mode'] === $card['mode'] && trim($entry['subject']) !== '' && trim($entry['roomLabel'] ?? '') !== ''
            && empty($card['standardTemplate']) && (empty($card['lab']) || trim($card['instructor']) !== '')
            && isset($card['parts'][$entry['part']]) && $entry['day'] >= 0 && $entry['day'] <= 6
            && $entry['start'] >= 7 && $entry['end'] <= 19 && fmod($entry['start'], 0.5) === 0.0
            && abs(($entry['end'] - $entry['start']) * 60 - $card['parts'][$entry['part']]) < 0.001
            && ($card['mode'] === 'schedule' ? empty($entry['date']) : PlacementConflicts::dateInTerm($entry['date'] ?? null, $term, $entry['day']));
    }
}
