<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassCatalog;
use App\Scheduling\ClassSetupWrites;
use App\Scheduling\DraftRules;
use App\Scheduling\TermWrites;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProposalReview
{
    public function __construct(
        private AcademicHorizon $terms,
        private TermWrites $writes,
        private ClassSetupWrites $setup,
        private ClassCatalog $catalog,
        private DraftRules $rules,
        private Proposals $proposals,
    ) {}

    public function list(string $owner, string $term): array
    {
        $row = $this->terms->find($term);
        $proposals = DB::table(Proposals::TABLE)->where('owner_id', $owner)
            ->where(fn ($query) => $query->where('term_id', $term)->orWhere('status', 'pending'))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByDesc('generation')->limit(21)->get();
        $pending = $proposals->firstWhere('status', 'pending');
        if ($pending) {
            $pending = $pending->term_id === $term ? $this->view($pending, $row) : $this->identity($pending);
        }
        $history = $proposals->where('status', '!=', 'pending')->take(20)
            ->map(fn (object $proposal) => $this->view($proposal, $row))->values()->all();

        return compact('pending', 'history');
    }

    public function decide(string $owner, string $term, string $id, string $request, int $version, string $decision): array
    {
        return $this->writes->locked($term, function (object $row) use ($owner, $id, $request, $version, $decision) {
            $proposal = $this->owned($owner, $row, $id);
            $status = $decision === 'approve' ? 'approved' : 'declined';
            if ($proposal->status !== 'pending') {
                abort_unless($proposal->decision_request === $request && $proposal->status === $status
                    && (int) $proposal->decision_version === $version, 409, 'This proposal was already decided.');

                return Proposals::decode($proposal->decision_receipt);
            }
            $this->assertVersion($proposal, $version);
            $revision = (int) $row->revision;
            if ($decision === 'approve') {
                $this->proposals->assertCurrent($proposal, $row);
                $draft = $this->setup->state($row);
                $candidate = Proposals::decode($proposal->candidate);
                $this->validate($row, $draft, $candidate);
                $transfers = $candidate['transferEffects'] ?? [];
                unset($candidate['transferEffects']);
                abort_unless(ProposalTransfers::dependenciesCurrent($row, $transfers), 409,
                    'Departmental source ownership changed. Decline and review the current source.');
                if (ProposalDiff::changed($draft, $candidate)) {
                    if (! empty($candidate['subjectEffects'])) {
                        $candidate = $this->setup->commitSubjectEffects($row, $candidate);
                    }
                    DB::table('scheduling.drafts')->updateOrInsert(['term_id' => $row->id], [
                        'state' => $this->encode($candidate), 'updated_at' => now(), 'updated_by' => $owner,
                    ]);
                    DB::table('scheduling.terms')->where('id', $row->id)->update(['revision' => ++$revision]);
                }
                ProposalTransfers::commit($row, $transfers, $revision);
            }

            $receipt = array_replace($this->identity($proposal), [
                'status' => $status, 'revision' => $revision, 'decidedAt' => now()->toIso8601String(),
            ]);
            DB::table(Proposals::TABLE)->where('id', $id)->update([
                'status' => $status, 'decision_request' => $request, 'decision_version' => $version,
                'decision_receipt' => $this->encode($receipt), 'decided_at' => $receipt['decidedAt'],
            ]);

            return Proposals::decode(DB::table(Proposals::TABLE)->where('id', $id)->value('decision_receipt'));
        });
    }

    public function refresh(string $owner, string $term, string $id, int $version): array
    {
        return $this->writes->locked($term, function (object $row) use ($owner, $id, $version) {
            $proposal = $this->owned($owner, $row, $id);
            abort_unless($proposal->status === 'pending', 409, 'This proposal was already decided.');
            $this->assertVersion($proposal, $version);
            abort_if(AcademicHorizon::status($row)['closed'], 422, 'This term is closed.');
            $current = Proposals::decode($proposal->candidate);
            if (! empty($current['subjectEffects'])) {
                abort_if((int) $proposal->base_revision !== (int) $row->revision || ! $this->setup->subjectEffectsCurrent($row, $current['subjectEffects']),
                    409, 'The affected subject catalog changed. Decline and review the current draft.');
            }
            if (! empty($current['transferEffects'])) {
                abort_if((int) $proposal->base_revision !== (int) $row->revision || ! ProposalTransfers::dependenciesCurrent($row, $current['transferEffects']),
                    409, 'The underlying transfer changed. Decline and review the latest file.');
            }
            if ((int) $proposal->base_revision === (int) $row->revision) {
                return $this->view($proposal, $row);
            }
            abort_if(isset(Proposals::decode($proposal->command)['plan']), 409,
                'This plan was selected for an earlier timetable. Decline it and ask for new options.');

            $draft = $this->setup->state($row);
            $baseline = Proposals::decode($proposal->baseline);
            $initial = $this->replay($baseline, Proposals::decode($proposal->initial), $draft);
            $candidate = $this->replay($baseline, Proposals::decode($proposal->candidate), $draft);
            $this->validate($row, $draft, $initial);
            $this->validate($row, $draft, $candidate);
            $update = ['base_revision' => (int) $row->revision, 'version' => $version + 1,
                'baseline' => $this->encode($draft), 'initial' => $this->encode($initial), 'candidate' => $this->encode($candidate)];
            DB::table(Proposals::TABLE)->where('id', $id)->update($update);

            return $this->view((object) array_replace((array) $proposal, $update), $row);
        });
    }

    private function replay(array $baseline, array $proposed, array $latest): array
    {
        $prior = array_column($baseline['entries'], null, 'id');
        $desired = array_column($proposed['entries'], null, 'id');
        $entries = array_column($latest['entries'], null, 'id');
        $oldCards = array_column($baseline['cards'], null, 'id');
        $currentCards = array_column($latest['cards'], null, 'id');
        foreach (array_keys($prior + $desired) as $id) {
            $before = $prior[$id] ?? null;
            $after = $desired[$id] ?? null;
            if ($before == $after) {
                continue;
            }
            $card = ($before ?? $after)['cardId'];
            abort_unless(($entries[$id] ?? null) == $before && ($oldCards[$card] ?? null) == ($currentCards[$card] ?? null),
                409, 'The draft changed a booking or card in this proposal. Review both versions before deciding.');
            if ($after === null) {
                unset($entries[$id]);
            } else {
                $entries[$id] = $after;
            }
        }

        foreach (ProposalDiff::records($baseline['cards'], $baseline['cards'], $proposed['cards']) as $change) {
            $id = ($change['before'] ?? $change['current'])['id'];
            abort_unless(($currentCards[$id] ?? null) == $change['before'], 409, 'The draft changed a card in this proposal.');
            if ($change['current'] === null) {
                unset($currentCards[$id]);
            } else {
                $currentCards[$id] = $change['current'];
            }
        }

        $suspensions = $latest['suspensions'];
        if ($proposed['suspensions'] != $baseline['suspensions']) {
            abort_unless($suspensions == $baseline['suspensions'], 409, 'The draft changed the affected suspensions.');
            $suspensions = $proposed['suspensions'];
        }

        $setup = $latest['setup'];
        if ($proposed['setup'] != $baseline['setup']) {
            abort_unless($setup == $baseline['setup'], 409, 'The draft changed the affected section setup.');
            $setup = $proposed['setup'];
        }

        return array_replace($latest, ['cards' => array_values($currentCards), 'entries' => array_values($entries), 'suspensions' => $suspensions, 'setup' => $setup]);
    }

    private function validate(object $row, array $draft, array $candidate): void
    {
        $editable = ['entries', 'cards', 'suspensions', 'setup', 'subjectEffects', 'transferEffects'];
        abort_unless(Arr::except($draft, $editable) == Arr::except($candidate, $editable), 422, 'The proposal includes an unsupported draft change.');
        // A candidate can unplace a booking and remove its card in separate validated saves.
        $keptCards = array_fill_keys(array_column($candidate['cards'], 'id'), true);
        $remaining = array_values(array_filter($draft['entries'], fn ($entry) => isset($keptCards[$entry['cardId']])));
        abort_if($draft['locked'] && count($remaining) !== count($draft['entries']), 422, 'Unlock the schedule before removing bookings.');
        $draft['entries'] = $remaining;
        if ($draft['setup'] != $candidate['setup']) {
            $draft = $this->setup->baselineForCandidateSections($row, $draft, $candidate);
        }
        $result = $this->rules->schedule($candidate, $draft, $this->catalog->forTerm($row, $candidate['setup'], $candidate['subjectEffects'] ?? []), $row);
        abort_unless($result['suspensions'] == $candidate['suspensions'], 422, 'A placement would change an existing suspension. Review it first.');
    }

    private function owned(string $owner, object $term, string $id): object
    {
        return DB::table(Proposals::TABLE)->where(['id' => $id, 'owner_id' => $owner, 'term_id' => $term->id])->lockForUpdate()->first()
            ?? abort(404);
    }

    private function assertVersion(object $proposal, int $version): void
    {
        abort_unless((int) $proposal->version === $version, 409, 'This proposal changed. Review the latest comparison before deciding.');
    }

    private function identity(object $proposal): array
    {
        return ['id' => $proposal->id, 'termId' => $proposal->term_id, 'chatId' => $proposal->chat_id,
            'version' => (int) $proposal->version, 'status' => $proposal->status];
    }

    private function view(object $proposal, object $term): array
    {
        $before = Proposals::decode($proposal->baseline);
        $tuki = Proposals::decode($proposal->initial);
        $current = Proposals::decode($proposal->candidate);

        $catalogChange = ! empty($current['subjectEffects']);
        $transfers = $current['transferEffects'] ?? [];
        $pending = $proposal->status === 'pending';
        $plan = Proposals::decode($proposal->command)['plan'] ?? null;
        $changes = ProposalDiff::records($before['entries'], $tuki['entries'], $current['entries']);
        $summary = null;
        if ($plan !== null) {
            $summary = $this->planSummary($plan, $before, $tuki, $current, $changes);
            $moving = array_fill_keys($summary['movedBookingIds'], true);
            // Start with current disruptions. Restored bookings still belong in the item history.
            $priority = static fn (array $change): int => isset($moving[$change['before']['id'] ?? '']) ? 0 : 1;
            usort($changes, fn (array $a, array $b): int => $priority($a) <=> $priority($b));
        }

        return $this->identity($proposal) + [
            'baseRevision' => (int) $proposal->base_revision,
            'stale' => $pending && ((int) $proposal->base_revision !== (int) $term->revision
                || ($catalogChange && ! $this->setup->subjectEffectsCurrent($term, $current['subjectEffects']))
                || ! ProposalTransfers::dependenciesCurrent($term, $transfers)),
            'canRefresh' => ! $catalogChange && $transfers === [] && $plan === null,
            'closed' => AcademicHorizon::status($term)['closed'], 'createdAt' => $proposal->created_at,
            'changes' => $changes,
            'cardChanges' => ProposalDiff::records($before['cards'], $tuki['cards'], $current['cards']),
            'setupChanges' => ProposalDiff::setup($before, $tuki, $current),
            'subjectChanges' => ProposalDiff::subjects($tuki, $current),
            'transfers' => ProposalTransfers::summarize($term, $proposal->owner_id, $transfers),
            'adjustments' => Proposals::decode($proposal->adjustments),
            'receipt' => $proposal->decision_receipt === null ? null : Proposals::decode($proposal->decision_receipt),
        ] + ($summary === null ? [] : ['plan' => $summary]);
    }

    private function planSummary(array $plan, array $before, array $tuki, array $current, array $changes): array
    {
        $partKey = static fn (array $part): string => $part['cardId'].':'.$part['part'];
        $baselineParts = array_fill_keys(array_map($partKey, $before['entries']), true);
        $initialParts = array_fill_keys(array_map($partKey, $tuki['entries']), true);
        $currentParts = array_fill_keys(array_map($partKey, $current['entries']), true);
        $reasons = array_combine(array_map($partKey, $plan['outstanding']), array_column($plan['outstanding'], 'reason'));
        $seen = $outstanding = [];
        $alreadyPlaced = $newlyPlaced = 0;
        foreach ($plan['requested'] as $part) {
            $key = $partKey($part);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            if (isset($currentParts[$key])) {
                if (isset($baselineParts[$key])) {
                    $alreadyPlaced++;
                } else {
                    $newlyPlaced++;
                }

                continue;
            }
            $reason = isset($initialParts[$key]) || isset($baselineParts[$key])
                ? 'This part was unplaced during review.'
                : ($reasons[$key] ?? 'No slot is assigned.');
            $outstanding[] = $part + ['reason' => $reason];
        }

        $movedBookingIds = [];
        $slot = ['roomId', 'day', 'start', 'end', 'date'];
        foreach ($changes as $change) {
            if ($change['before'] !== null && $change['current'] !== null
                && Arr::only($change['before'], $slot) != Arr::only($change['current'], $slot)) {
                $movedBookingIds[] = $change['before']['id'];
            }
        }

        return [
            'optionId' => $plan['optionId'], 'section' => $plan['section'],
            'requested' => count($seen), 'scheduled' => $alreadyPlaced + $newlyPlaced,
            'alreadyPlaced' => $alreadyPlaced, 'newlyPlaced' => $newlyPlaced,
            'outstanding' => $outstanding, 'movedBookingIds' => $movedBookingIds,
        ];
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }
}
