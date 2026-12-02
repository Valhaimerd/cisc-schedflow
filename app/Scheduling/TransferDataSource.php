<?php

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;

/** A complete departmental statement covers one issuer, one room and one schedule type. */
class TransferDataSource
{
    public static function compare(object $term, array &$rows, array $existing, array $source): void
    {
        $dataset = $source['dataset'];
        $records = $existing[$dataset];
        $query = DB::table('scheduling.transfer_sources')->where(self::scope($term, $source));
        $prior = (clone $query)->where('issuer', $source['issuer'])->first();
        $repeat = $prior && $prior->version === $source['version'];
        abort_if(! $repeat && ($prior->version ?? '') !== $source['previousVersion'], 409, 'The previous departmental version does not match the accepted version for this scope.');
        $members = $prior ? json_decode($prior->members, true, flags: JSON_THROW_ON_ERROR) : [];
        $other = [];
        $otherSources = DB::table('scheduling.transfer_sources')->where(['term_id' => $term->id, 'dataset' => $dataset])
            ->where(fn ($q) => $q->where('venue', '!=', $source['venue'])->orWhere('issuer', '!=', $source['issuer']));
        foreach ($otherSources->pluck('members') as $json) {
            $other += json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        }
        $incoming = [];
        foreach ($rows as &$row) {
            abort_unless($row['dataset'] === $dataset, 422, 'A complete departmental release must contain only the selected placement dataset.');
            $id = $row['after']['id'];
            $incoming[$id] = true;
            if (isset($other[$id])) {
                self::block($row, 'A different issuer or venue already covers this booking.');
            } elseif (($row['after']['room_id'] ?? '') !== $source['venue']) {
                self::block($row, 'Choose the exact venue ID declared for this source or correct the coverage.');
            } elseif ($row['before'] && $row['before']['room_id'] !== $source['venue']) {
                self::block($row, 'This booking currently belongs to a different venue. Correct it through the owning venue.');
            } elseif (isset($members[$id]) && (! isset($records[$id]) || self::digest($records[$id]) !== $members[$id])) {
                self::block($row, 'This source booking changed in the workspace. Reconcile it with the issuer before replacing it.');
            } elseif ($repeat && (! isset($members[$id]) || $row['status'] !== 'unchanged')) {
                self::block($row, 'This version already exists with different content. Supply the corrected release version.');
            }
        }
        unset($row);
        foreach (array_diff_key($members, $incoming) as $id => $hash) {
            $key = $dataset.':withdraw:'.$id;
            $before = $records[$id] ?? [];
            $row = ['key' => $key, 'dataset' => $dataset, 'row' => 'previous release', 'label' => $before['card_id'] ?? $id, 'before' => $before, 'after' => [],
                'status' => 'update', 'message' => 'Withdraw this previously accepted placement. Its card stays in the draft.', 'calendar' => [], 'removeId' => $id];
            if ($repeat) {
                self::block($row, 'This version already exists. Supply the corrected release version for a withdrawal.');
            } elseif (! $before || self::digest($before) !== $hash || isset($other[$id])) {
                self::block($row, 'The saved booking changed since the previous release. Resolve its source before withdrawal.');
            }
            $rows[$key] = $row;
        }
    }

    public static function record(object $term, array $source, array $rows, array $state, array $catalog, string $batch): void
    {
        $members = [];
        $saved = TransferData::rows($state, $catalog)[$source['dataset']];
        foreach ($rows as $row) {
            if (isset($row['removeId'])) {
                continue;
            }
            $id = $row['after']['id'];
            abort_unless(isset($saved[$id]), 422, 'This source still has an unresolved placement.');
            $members[$id] = self::digest($saved[$id]);
        }
        DB::table('scheduling.transfer_sources')->updateOrInsert(self::scope($term, $source) + ['issuer' => $source['issuer']], [
            'version' => $source['version'], 'members' => json_encode((object) $members, JSON_THROW_ON_ERROR), 'batch_id' => $batch,
        ]);
    }

    private static function scope(object $term, array $source): array
    {
        return ['term_id' => $term->id, 'dataset' => $source['dataset'], 'venue' => $source['venue']];
    }

    private static function block(array &$row, string $message): void
    {
        $row['status'] = 'blocked';
        $row['message'] = $message;
    }

    private static function digest(array $row): string
    {
        ksort($row);

        return hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
    }
}
