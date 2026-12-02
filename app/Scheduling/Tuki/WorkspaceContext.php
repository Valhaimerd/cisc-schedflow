<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\PublishTerm;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class WorkspaceContext
{
    public function __construct(private Proposals $proposals) {}

    public function snapshot(string $termId, string $view = 'draft', ?string $owner = null): array
    {
        abort_unless(in_array($view, ['draft', 'published'], true), 422);
        // Join the draft and its revision in one read so they describe the same save.
        $term = app(AcademicHorizon::class)->find($termId);
        if ($view === 'published') {
            $release = PublishTerm::latestRelease($termId, ['working_revision', 'entries',
                'draft_checkpoint->calendar->startsOn as approved_start', 'draft_checkpoint->calendar->endsOn as approved_end']);
            $revision = $release ? (int) $release->working_revision : null;
            $entries = json_decode($release->entries ?? '[]', true, flags: JSON_THROW_ON_ERROR);
            $cards = $entries;
            $start = $release->approved_start ?? null;
            $end = $release->approved_end ?? null;
        } else {
            $draft = DB::table('scheduling.terms as t')->leftJoin('scheduling.drafts as d', 'd.term_id', '=', 't.id')
                ->where('t.id', $termId)->first(['t.*', 'd.state']);
            $revision = (int) $draft->revision;
            $pending = $owner && $this->proposals->available() ? $this->proposals->pending($owner, $termId) : null;
            $state = Proposals::decode($pending->candidate ?? $draft->state ?? '{}');
            $cards = $state['cards'] ?? [];
            $entries = $state['entries'] ?? [];
            $start = $draft->starts_on ?? null;
            $end = $draft->ends_on ?? null;
        }

        return ['termId' => $termId, 'year' => (int) $term->academic_year_start, 'semester' => (int) $term->semester,
            'startsOn' => $start, 'endsOn' => $end,
            'calendarConfirmed' => $view === 'draft' ? (bool) ($draft->calendar_confirmed ?? false) : $start !== null && $end !== null,
            'view' => $view, 'revision' => $revision, 'cards' => $cards, 'entries' => $entries,
            'draftState' => $state ?? null, 'termRecord' => $draft ?? $term]
            + (isset($pending) ? ['proposal' => $this->proposals->context($pending)] : []);
    }

    public function projection(array $snapshot, ?string $selection): array
    {
        $record = $selection === null ? null : collect($snapshot['cards'])->firstWhere('id', $selection) ?? abort(404);

        return Arr::except($snapshot, ['cards', 'entries', 'startsOn', 'endsOn', 'calendarConfirmed', 'draftState', 'termRecord']) + ['selection' => $record === null ? null
            : Arr::only($record, ['id', 'mode', 'subject', 'label', 'section', 'roomLabel'])];
    }
}
