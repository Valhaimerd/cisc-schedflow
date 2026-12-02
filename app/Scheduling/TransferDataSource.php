<?php

namespace App\Scheduling;

use Illuminate\Support\Facades\DB;

/** A complete departmental statement covers one issuer, one room and one schedule type. */
class TransferDataSource
{
    public static function compare(object $term, array &$rows, array $existing, array $source, array $effects = []): void
    {
        $dataset = $source['dataset'];
        $records = $existing[$dataset];
        $sources = self::ownership($term, $dataset);
        foreach ($effects as $effect) {
            $staged = $effect['source'] ?? null;
            if ($staged && $staged['dataset'] === $dataset) {
                $sources[self::sourceKey($staged)] = $staged + ['members' => $effect['members']];
            }
        }
        $scopeKey = self::sourceKey($source);
        $prior = $sources[$scopeKey] ?? null;
        $repeat = $prior && $prior['version'] === $source['version'];
        abort_if(! $repeat && ($prior['version'] ?? '') !== $source['previousVersion'], 409, 'The previous departmental version does not match the accepted version for this scope.');
        $members = $prior['members'] ?? [];
        $other = [];
        foreach ($sources as $key => $otherSource) {
            if ($key !== $scopeKey) {
                $other += $otherSource['members'];
            }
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
        self::recordMembers($term, $source, self::members($source, $rows, $state, $catalog), $batch);
    }

    public static function members(array $source, array $rows, array $state, array $catalog): array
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
        return $members;
    }

    public static function recordMembers(object $term, array $source, array $members, string $batch): void
    {
        DB::table('scheduling.transfer_sources')->updateOrInsert([
            'term_id' => $term->id, 'dataset' => $source['dataset'], 'venue' => $source['venue'], 'issuer' => $source['issuer'],
        ], [
            'version' => $source['version'], 'members' => json_encode((object) $members, JSON_THROW_ON_ERROR), 'batch_id' => $batch,
        ]);
    }

    public static function fingerprint(object $term, string $dataset): string
    {
        return hash('sha256', json_encode(self::ownership($term, $dataset), JSON_THROW_ON_ERROR));
    }

    private static function ownership(object $term, string $dataset): array
    {
        $rows = DB::table('scheduling.transfer_sources')->where(['term_id' => $term->id, 'dataset' => $dataset])
            ->orderBy('venue')->orderBy('issuer')->get(['issuer', 'venue', 'version', 'members']);
        $sources = [];
        foreach ($rows as $record) {
            $source = (array) $record;
            $source['members'] = json_decode($record->members, true, flags: JSON_THROW_ON_ERROR);
            ksort($source['members']);
            $sources[self::sourceKey($source)] = $source;
        }

        return $sources;
    }

    private static function sourceKey(array $source): string
    {
        return json_encode([$source['venue'], $source['issuer']], JSON_THROW_ON_ERROR);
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
