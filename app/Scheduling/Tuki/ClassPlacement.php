<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassCatalog;
use App\Scheduling\DraftRules;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ClassPlacement
{
    private const SLOT_FIELDS = ['roomId', 'roomLabel', 'day', 'start', 'end'];

    public function __construct(private ClassCatalog $catalog, private DraftRules $rules) {}

    public function simulate(object $term, array $state, array $command, bool $alternatives = true): array
    {
        $command = Validator::make($command, [
            'cardId' => 'required|string|max:160', 'part' => 'required|integer|min:0|max:2',
            'bookingId' => 'nullable|string|max:190', 'roomId' => 'required|string|max:180',
            'day' => 'required|integer|min:0|max:6', 'start' => 'required|numeric|min:7|max:18.5',
            'fixedRoom' => 'sometimes|boolean', 'fixedTime' => 'sometimes|boolean',
        ])->validate();
        $command['part'] = (int) $command['part'];
        $command['day'] = (int) $command['day'];
        $command['start'] = (float) $command['start'];
        $card = $this->card($state, $command);
        $entries = array_column($state['entries'], null, 'id');
        $before = collect($entries)->first(fn (array $entry) => $entry['cardId'] === $command['cardId'] && $entry['part'] === $command['part']);
        $id = $before['id'] ?? "placement-{$card['id']}-{$command['part']}";
        abort_if(isset($command['bookingId']) && $id !== $command['bookingId'], 422, 'Choose a booking belonging to this card part.');
        abort_if($before === null && isset($entries[$id]), 422, 'This card part would duplicate an existing booking ID.');
        $command['bookingId'] = $id;

        if (AcademicHorizon::status($term)['closed']) {
            return $this->blocked($command, $before, 'This term is closed.');
        }
        $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
        try {
            return $this->check($term, $state, $command, $entries, $before, $catalog);
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 422) {
                throw $error;
            }
            $reason = $error->getMessage();
            $options = $alternatives && str_contains($reason, 'has a conflicting booking')
                ? $this->alternatives($term, $state, $command, $entries, $before, $catalog)
                : [];

            return $this->blocked($command, $before, $reason, $options);
        }
    }

    public function assertScope(array $state, array $candidate, array $command): void
    {
        $card = $this->card($state, $command);
        $entries = array_column($state['entries'], null, 'id');
        $id = $command['bookingId'];
        $before = $entries[$id] ?? null;
        abort_if($before && ($before['cardId'] !== $command['cardId'] || $before['part'] !== $command['part']),
            422, 'Choose a booking belonging to this card part.');
        $expected = $state;
        $entries[$id] = $this->expectedEntry($card, $before, $command);
        $expected['entries'] = array_values($entries);

        abort_unless($this->same($expected, $candidate), 422, 'The proposed schedule changes records beyond the requested card part and slot.');
    }

    private function card(array $state, array $command): array
    {
        $card = array_column($state['cards'], null, 'id')[$command['cardId']] ?? null;
        abort_unless(($card['mode'] ?? null) === 'schedule' && isset($card['parts'][$command['part']]),
            422, 'Choose an existing class card part in this term.');

        return $card;
    }

    private function check(object $term, array $state, array $command, array $entries, ?array $before, array $catalog): array
    {
        $id = $command['bookingId'];
        $entries[$id] = ['id' => $id] + Arr::only($command, ['cardId', 'part', 'roomId', 'day', 'start']);
        $validated = $this->rules->schedule(['cards' => $state['cards'], 'entries' => array_values($entries)], $state, $catalog, $term);
        $validatedEntry = array_column($validated['entries'], null, 'id')[$id];
        // Keep unchanged records as saved. The ordinary validator also normalizes display fields.
        $slot = Arr::only($validatedEntry, self::SLOT_FIELDS);
        if (($before['roomId'] ?? null) === $slot['roomId']) {
            unset($slot['roomLabel']);
        }
        $after = $before ? array_replace($before, $slot) : $validatedEntry;
        $entries = array_column($state['entries'], null, 'id');
        $entries[$id] = $after;
        $candidate = array_replace($state, ['entries' => array_values($entries)]);
        $this->assertScope($state, $candidate, $command);

        return ['status' => $this->same($before, $after) ? 'unchanged' : 'ready',
            'state' => $candidate, 'command' => $command, 'before' => $before, 'after' => $after, 'options' => []];
    }

    private function expectedEntry(array $card, ?array $before, array $command): array
    {
        $rooms = $this->catalog->rooms();
        $external = $card['externalVenue'] ?? null;
        $roomLabel = $rooms[$command['roomId']] ?? $external['name'] ?? null;
        $slot = Arr::only($command, ['roomId', 'day', 'start']) + [
            'roomLabel' => $roomLabel, 'end' => $command['start'] + $card['parts'][$command['part']] / 60,
        ];
        if ($before !== null) {
            if ($before['roomId'] === $command['roomId']) {
                unset($slot['roomLabel']);
            }

            return array_replace($before, $slot);
        }

        $display = DraftRules::placementDisplay($card);
        $display['students'] ??= null;
        foreach (['label', 'section', 'instructor'] as $field) {
            $display[$field] ??= '';
        }
        $entry = $display + ['id' => $command['bookingId']] + Arr::only($command, ['cardId', 'part']) + $slot;
        if (! isset($rooms[$command['roomId']])) {
            $entry += ['source' => 'partner', 'externalStatus' => 'confirmed'];
        }

        return $entry;
    }

    private function same(mixed $left, mixed $right): bool
    {
        if (is_array($left) && is_array($right)) {
            if (count($left) !== count($right)) {
                return false;
            }
            foreach ($left as $key => $value) {
                if (! array_key_exists($key, $right) || ! $this->same($value, $right[$key])) {
                    return false;
                }
            }

            return true;
        }

        return $left === $right || ((is_int($left) || is_float($left)) && (is_int($right) || is_float($right)) && $left == $right);
    }

    private function blocked(array $command, ?array $before, string $reason, array $options = []): array
    {
        return ['status' => 'blocked', 'command' => $command, 'before' => $before, 'after' => null, 'reason' => $reason, 'options' => $options];
    }

    private function alternatives(object $term, array $state, array $command, array $entries, ?array $before, array $catalog): array
    {
        $rooms = array_diff(array_keys($this->catalog->rooms()), [$command['roomId']]);
        $times = [];
        for ($halfHour = 1; $halfHour <= 23; $halfHour++) {
            foreach ([$command['start'] - $halfHour / 2, $command['start'] + $halfHour / 2] as $start) {
                if ($start >= 7 && $start <= 18.5) {
                    $times[] = $start;
                }
            }
        }
        $options = [];
        $sameTime = array_map(fn (string $room) => ['roomId' => $room], $rooms);
        $sameRoom = array_map(fn (float $start) => ['start' => $start], $times);
        foreach ([$command['fixedRoom'] ?? false ? [] : $sameTime, $command['fixedTime'] ?? false ? [] : $sameRoom] as $slots) {
            foreach ($slots as $slot) {
                try {
                    $option = $this->check($term, $state, array_replace($command, $slot), $entries, $before, $catalog);
                    unset($option['state'], $option['options']);
                    $options[] = $option;
                    break;
                } catch (HttpExceptionInterface $error) {
                    if ($error->getStatusCode() !== 422) {
                        throw $error;
                    }
                }
            }
        }

        return $options;
    }
}
