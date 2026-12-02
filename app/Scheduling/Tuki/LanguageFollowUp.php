<?php

namespace App\Scheduling\Tuki;

class LanguageFollowUp
{
    public function resolve(array $intent, array $snapshot, ?string $selection, array $memory): array
    {
        $choice = $intent['intent'] === 'select_option';
        $confirm = $intent['confirmSlot'] ?? false;
        if (! $choice && ! $confirm && $intent['intent'] !== 'correct') {
            return $intent;
        }

        $previous = $memory['previous'] ?? null;
        $meta = $previous['metadata'] ?? [];
        $before = $meta['interpretation'] ?? [];
        // Ordinals only have meaning within the exact list visible to this registrar.
        if (! $previous || ($memory['replyTo'] ?? null) !== $previous['requestId']
            || ($meta['view'] ?? null) !== $snapshot['view'] || $meta['revision'] !== $snapshot['revision']
            || ($meta['proposal'] ?? null) != ($snapshot['proposal'] ?? null)
            || ($meta['inputSelection'] ?? null) !== $selection || ! $before) {
            return $this->stale($intent);
        }

        if ($confirm || ($choice && ! empty($before['placementOptions']))) {
            $command = $confirm
                ? ($before['placementCommand'] ?? null)
                : ($before['placementOptions'][$intent['ordinal'] - 1]['command'] ?? null);
            if (! $command || ! empty($before['prohibitMove']) || $intent['section'] !== null || $intent['labGroup'] !== null) {
                return $this->stale($intent);
            }
            $intent['confirmedPlacement'] = $command;
            $intent['operation'] = $intent['explicitStage'] ? 'move' : 'feasibility';

            return $intent;
        }

        if ($choice) {
            $index = $intent['ordinal'] - 1;
            $booking = $before['options'][$index]['bookingId'] ?? null;
        } else {
            $booking = $before['arguments']['bookingId'] ?? null;
        }
        if (! $booking) {
            $missingField = match ($before['reason'] ?? null) {
                'missing_time' => 'start',
                'unconfirmed_room' => 'room',
                'unconfirmed_code' => 'code',
                default => null,
            };
            if ($choice || ! $missingField || $intent[$missingField] === null) {
                return $this->stale($intent);
            }
            // Re-run the original lookup with the corrected field. It can still yield several bookings.
        }

        $operation = $before['operation'] ?? $before['requestedIntent'];
        if (! in_array($operation, ['move', 'feasibility'], true)) {
            return $this->stale($intent);
        }
        $intent['operation'] = $operation;
        $intent['resolvedBookingId'] = $booking;
        $intent['listRevision'] = $meta['revision'];
        $intent['prohibitMove'] = $intent['prohibitMove'] || $before['prohibitMove'];
        $explicitDay = $intent['day'];
        foreach (['day', 'start', 'room', 'component', 'section', 'code', 'part', 'labGroup'] as $field) {
            // The registrar's explicit choice resolves the uncertain identifier.
            if ($choice && $field === 'code' && $before['reason'] === 'unconfirmed_code') {
                continue;
            }
            if ($intent[$field] === null) {
                $intent[$field] = $before[$field] ?? null;
            }
        }
        if ($intent['datePhrase'] === null && isset($before['date']) && $intent['day'] === ($before['day'] ?? null)) {
            $intent['date'] = $before['date'];
        }
        if ($intent['datePhrase'] !== null && $explicitDay === null) {
            $intent['day'] = null;
        }

        return $intent;
    }

    private function stale(array $intent): array
    {
        $intent['clarify'] = 'stale-options';
        $intent['explicitStage'] = false;

        return $intent;
    }
}
