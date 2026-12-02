<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\PublishTerm;
use App\Scheduling\TransferData;

class ReleaseAnswer
{
    public function __construct(private PublishTerm $publication) {}

    public function answer(string $owner, array $snapshot, string $question): ?array
    {
        $readiness = preg_match('/\b(?:ready (?:to publish|for publication)|publication readiness|publish blockers)\b/iu', $question);
        $comparison = preg_match('/\bcompare\s+(?:the\s+)?(?:schedule versions|(?:pending|published|released|saved|draft)\b[^.!?\n]{0,100}\b(?:schedules?|timetables?|versions?))\b/iu', $question);
        if (! $readiness && ! $comparison) {
            return null;
        }

        ['draft' => $draft, 'pending' => $pending] = $this->publication->inspectVersions($snapshot['termId'], $owner);
        $published = $draft['published'];
        $lines = [$published ? 'Published revision '.$published['revision'].' is the version guests and faculty see.' : 'The first publication is still pending.',
            'Saved private draft revision '.$draft['revision'].' has '.count($draft['entries']).' scheduled bookings.'];
        if ($pending) {
            $lines[] = 'Pending Tuki review has '.count($pending['entries']).' scheduled bookings.';
        }
        foreach (array_slice($draft['blockers'], 0, 4) as $blocker) {
            $lines[] = $blocker;
        }
        if ($pending && ($differences = array_diff($pending['blockers'], $draft['blockers']))) {
            $lines[] = 'Additional requirements for the pending timetable';
            array_push($lines, ...array_slice($differences, 0, 4));
        }
        if (! $pending && ! $draft['blockers']) {
            $lines[] = ($published['revision'] ?? null) === $draft['revision']
                ? 'The saved draft is already published.'
                : 'The saved draft passed the release checks. Use Publish when ready.';
        }
        $public = [];
        foreach ([...$draft['changes'], ...($pending['changes'] ?? [])] as $change) {
            $record = $change['before'] ?? $change['after'];
            $public[$record['id']] = $change['before'];
        }
        $private = array_column($draft['entries'], null, 'id');
        $candidate = array_column($pending['entries'] ?? [], null, 'id');
        foreach (array_slice($public, 0, 6, true) as $id => $entry) {
            $record = $entry ?? $private[$id] ?? $candidate[$id];
            $summary = "{$record['label']} · {$record['section']} · Published ".$this->slot($entry)
                .' · Draft '.$this->slot($private[$id] ?? null);
            $lines[] = $pending ? $summary.' · Pending '.$this->slot($candidate[$id] ?? null) : $summary;
        }
        if (count($public) > 6) {
            $lines[] = 'The publication review lists all '.count($public).' changed meetings.';
        }

        return ['content' => implode("\n", $lines), 'metadata' => ['source' => 'local', 'view' => $snapshot['view'],
            'revision' => $draft['revision'], 'publishedRevision' => $published['revision'] ?? null,
            'pendingVersion' => $pending['proposal']['version'] ?? null]];
    }

    private function slot(?array $entry): string
    {
        if (! $entry) {
            return 'unplaced';
        }
        $day = $entry['date'] ?? ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$entry['day']];

        return $day.' '.TransferData::displayTime($entry['start']).' in '.($entry['roomLabel'] ?? $entry['roomId']);
    }
}
