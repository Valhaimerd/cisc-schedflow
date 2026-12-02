<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;
use App\Scheduling\TransferDataSource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProposalTransfers
{
    public function __construct(private Proposals $proposals, private ClassCatalog $catalog) {}

    public function current(string $owner, object $term, ?array $token): ?object
    {
        $pending = $this->proposals->pending($owner, $term->id);
        abort_unless($token == $this->proposals->context($pending), 409, 'The private schedule version changed. Review the file again.');
        if ($pending) {
            $this->proposals->assertCurrent($pending, $term);
        }

        return $pending;
    }

    public function effect(object $term, object $batch, array $state, array $rows, array $outcome, array $changes,
        ?array $source, string $selection, string $actor = 'registrar'): array
    {
        $effect = ['batch' => Arr::only((array) $batch, ['id', 'term_id', 'actor_id', 'session_hash', 'expected_revision', 'source_hash', 'created_at', 'expires_at']),
            'actor' => $actor, 'selection' => $selection, 'outcome' => $outcome, 'changes' => $changes,
            'source' => $source, 'recordedAt' => now()->toIso8601String()];
        if ($source) {
            $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
            $effect['members'] = TransferDataSource::members($source, $rows, $state, $catalog);
            $effect['ownershipFingerprint'] = TransferDataSource::fingerprint($term, $source['dataset']);
        }

        return $effect;
    }

    public function replay(?object $proposal, string $id, string $selection, string $session, ?array $token): ?array
    {
        if ($proposal) {
            $effects = Proposals::decode($proposal->candidate)['transferEffects'] ?? [];
            foreach ($effects as $effect) {
                if ($effect['batch']['id'] === $id) {
                    abort_unless(hash_equals($effect['batch']['session_hash'], $session), 404, 'This review is unavailable in this session.');
                    abort_unless(self::reviewToken($effect) == $token, 409, 'This file review belongs to a different schedule version.');
                    abort_unless(hash_equals($effect['selection'], $selection), 409, 'This review was already applied with a different selection.');

                    return $effect['outcome'];
                }
            }
        }

        return null;
    }

    public static function dependenciesCurrent(object $term, array $effects): bool
    {
        $seen = [];
        foreach ($effects as $effect) {
            if ($source = $effect['source']) {
                $dataset = $source['dataset'];
                $seen[$dataset] ??= TransferDataSource::fingerprint($term, $dataset);
                if (! hash_equals($effect['ownershipFingerprint'], $seen[$dataset])) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function commit(object $term, array $effects, int $revision): void
    {
        foreach ($effects as $effect) {
            $batch = $effect['batch'];
            DB::table('scheduling.transfer_batches')->updateOrInsert(['id' => $batch['id']], $batch + [
                'review' => null, 'selection_hash' => $effect['selection'], 'result' => json_encode([
                    'outcome' => $effect['outcome'], 'changes' => $effect['changes'], 'source' => $effect['source'],
                    'appliedAt' => now()->toIso8601String(), 'committedRevision' => $revision,
                    'reviewedProposal' => self::reviewToken($effect),
                ], JSON_THROW_ON_ERROR),
            ]);
            if ($effect['source']) {
                TransferDataSource::recordMembers($term, $effect['source'], $effect['members'], $batch['id']);
            }
        }
    }

    private static function reviewToken(array $effect): ?array
    {
        if ($effect['actor'] === 'tuki') {
            return null;
        }
        $token = $effect['outcome']['proposal'];

        return ['id' => $token['id'], 'version' => $token['version'] - 1];
    }

    public static function summarize(object $term, string $owner, array $effects): array
    {
        return array_map(function (array $effect) use ($term, $owner) {
            $changes = $effect['changes'];
            $evidence = array_column($changes, 'evidence');
            if ($evidence) {
                $available = app(Attachments::class)->available($owner, $term->id, $evidence[0]['chatId'],
                    array_values(array_unique(array_column($evidence, 'attachmentId'))));
                foreach ($changes as &$change) {
                    if (isset($change['evidence'])) {
                        $change['evidence']['available'] = isset($available[$change['evidence']['attachmentId']]);
                    }
                }
                unset($change);
            }

            return ['id' => $effect['batch']['id'], 'actor' => $effect['actor'], 'changes' => $changes,
                'recordedAt' => $effect['recordedAt'], 'source' => $effect['source']];
        }, $effects);
    }
}
