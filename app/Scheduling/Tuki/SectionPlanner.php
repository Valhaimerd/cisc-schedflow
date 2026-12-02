<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\AcademicHorizon;
use App\Scheduling\ClassCatalog;
use App\Scheduling\DraftRules;
use App\Scheduling\PlacementConflicts;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SectionPlanner
{
    private const GROUP_TRIALS = 1200;

    private const SEARCH_TRIALS = 30_000;

    private const SEARCH_NANOSECONDS = 2_000_000_000;

    private const POLL_NANOSECONDS = 50_000_000;

    private const UNKNOWN_EXTERNAL = 'No confirmed off-map time was supplied. Check the external commitment before scheduling.';

    public function __construct(private ClassCatalog $catalog, private DraftRules $rules) {}

    public function plan(object $term, array $state, string $section): array
    {
        return $this->planScope($term, $state, $section);
    }

    /** The stop callback can distinguish a validated attempt from an in-progress poll. */
    public function planSemester(object $term, array $state, ?callable $stop = null, array $movableBookingIds = []): array
    {
        return $this->planScope($term, $state, null, $stop, $movableBookingIds);
    }

    private function planScope(object $term, array $state, ?string $section, ?callable $stop = null, array $movableBookingIds = []): array
    {
        $started = hrtime(true);
        $state += ['setup' => $this->catalog->defaults(), 'cards' => [], 'entries' => [], 'suspensions' => [],
            'locked' => false, 'externalLocked' => false];
        $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
        $cards = array_filter($state['cards'], fn (array $card) => $card['mode'] === 'schedule');
        if ($section === null) {
            return $this->search($term, $state, $catalog, $cards, null, $started, $stop, $movableBookingIds);
        }
        $name = $this->sectionName($section, $catalog, $cards);
        $key = ClassCatalog::key($name);
        $cards = array_filter($cards, fn (array $card) => ClassCatalog::key($this->section($card)) === $key);

        return $this->search($term, $state, $catalog, $cards, $name, $started, $stop);
    }

    private function sectionName(string $section, array $catalog, array $cards): string
    {
        $key = ClassCatalog::key($section);
        $sections = [];
        foreach ($catalog['sections'] as $row) {
            $sections[ClassCatalog::key($row['id'])] = $row['name'];
            $sections[ClassCatalog::key($row['name'])] = $row['name'];
        }
        foreach ($cards as $card) {
            $name = $this->section($card);
            if ($name !== '') {
                $sections[ClassCatalog::key($name)] ??= $name;
            }
        }

        return $sections[$key] ?? abort(422, 'Choose an exact section in this term.');
    }

    private function search(object $term, array $state, array $catalog, array $cards, ?string $section, int $started, ?callable $stop, array $movableBookingIds = []): array
    {
        $rooms = $this->catalog->rooms();
        $labs = array_filter($rooms, fn (string $name) => str_contains($name, 'Laboratory'));
        $closed = AcademicHorizon::status($term)['closed'];
        $instructors = array_fill_keys(array_map(ClassCatalog::key(...), $catalog['instructors']), true);
        $fixed = $requested = $reasons = $occupied = $occupiedIds = $pending = [];
        foreach ($state['entries'] as $entry) {
            $occupied[$entry['mode']][$entry['day']][] = $entry;
            $occupiedIds[$entry['id']] = true;
            $fixed[$entry['cardId']][$entry['part']] = $entry;
        }

        foreach ($cards as $card) {
            $group = $card['lab']['lectureId'] ?? $card['id'];
            $pending[$group]['cards'][$card['id']] = $card;
            foreach ($card['parts'] as $part => $minutes) {
                $key = $this->partKey($card['id'], $part);
                $requested[$key] = ['cardId' => $card['id'], 'part' => $part,
                    'label' => trim(($card['label'] ?? '').' '.($card['subject'] ?? '')), 'section' => $card['section']];
                if (isset($fixed[$card['id']][$part])) {
                    continue;
                }
                $pending[$group]['parts'][$key] = ['card' => $card, 'part' => $part, 'minutes' => $minutes];
                $reason = $this->unavailable($card, $closed, $state, $catalog, $rooms, $instructors);
                if (isset($occupiedIds["placement-{$card['id']}-$part"])) {
                    $reason ??= 'An existing booking uses this card part’s booking ID. Review that booking first.';
                }
                if ($reason !== null) {
                    $reasons[$key] = $reason;
                }
            }
        }
        $alreadyPlaced = count($requested) - array_sum(array_map(fn ($group) => count($group['parts'] ?? []), $pending));
        foreach ($pending as $id => $group) {
            if (empty($group['parts'])) {
                unset($pending[$id]);

                continue;
            }
            $lecture = $group['cards'][$id] ?? null;
            if ($lecture === null || array_diff($lecture['requiredLabComponentIds'] ?? [], array_column($group['cards'], 'componentId'))) {
                $reasons += array_fill_keys(array_keys($group['parts']), 'Build the complete lecture and required lab package first.');
            }
            $pending[$id]['hasLab'] = count($group['cards']) > 1 || ! empty($lecture['requiredLabComponentIds']);
        }
        uasort($pending, fn (array $a, array $b) => [$b['hasLab'], count($b['parts'])] <=> [$a['hasLab'], count($a['parts'])]
        );
        $unknownExternal = [];
        foreach ($reasons as $key => $reason) {
            if ($reason === self::UNKNOWN_EXTERNAL) {
                $unknownExternal[] = $requested[$key] + ['reason' => $reason];
            }
        }
        $fixedScope = [];
        foreach ($requested as $key => $part) {
            if ($entry = $fixed[$part['cardId']][$part['part']] ?? null) {
                $fixedScope[$key] = $entry;
            }
        }
        $movable = $this->movableParts($movableBookingIds, $fixedScope, $cards, $state, $catalog, $rooms, $instructors, $closed);
        $remainingTrials = self::SEARCH_TRIALS;
        $stopReason = null;
        $groupLimited = false;
        $lastPoll = $started - self::POLL_NANOSECONDS;
        $shouldStop = function (bool $completedAttempt = false) use ($started, $stop, &$lastPoll, &$remainingTrials, &$stopReason): bool {
            $now = hrtime(true);
            $stopReason ??= match (true) {
                $remainingTrials <= 0 => 'trial_limit',
                $now - $started >= self::SEARCH_NANOSECONDS => 'time_limit',
                default => null,
            };
            if ($stopReason === null && $stop !== null && ($completedAttempt || $now - $lastPoll >= self::POLL_NANOSECONDS)) {
                $lastPoll = $now;
                $stopReason = $stop($completedAttempt) ? 'stopped' : null;
            }

            return $stopReason !== null;
        };
        $options = [];
        foreach ([[0, 1, 2, 3, 4, 5, 6], [1, 2, 3, 4, 0, 5, 6], [2, 3, 4, 0, 1, 5, 6]] as $attempt => $days) {
            $candidate = $occupied;
            $additions = [];
            $outstanding = $reasons;
            $moving = $attempt === 2 ? $movable : [];
            foreach ($moving as $part) {
                $day = $part['before']['day'];
                $candidate['schedule'][$day] = array_filter($candidate['schedule'][$day], fn (array $row) => $row['id'] !== $part['before']['id']);
            }
            foreach ($pending as $group) {
                $parts = $group['parts'];
                if (array_intersect_key($outstanding, $parts)) {
                    $outstanding += array_fill_keys(array_keys($parts), 'Another part of this lecture or lab package is blocked.');

                    continue;
                }
                if ($shouldStop()) {
                    $outstanding += array_fill_keys(array_keys($parts), $stopReason === 'stopped'
                        ? 'The search stopped before this part could be placed.' : 'The search limit was reached before this part could be placed.');

                    continue;
                }
                // Try the most constrained parts first within a package. On failure, leave the package untouched.
                uasort($parts, fn (array $a, array $b) => [isset($b['card']['roomId']), ! empty($b['card']['lab']), $b['minutes']]
                    <=> [isset($a['card']['roomId']), ! empty($a['card']['lab']), $a['minutes']]
                );
                $trials = self::GROUP_TRIALS;
                $placements = $this->placeGroup(array_values($parts), 0, $candidate, $days, $rooms, $labs, $shouldStop, $trials, $remainingTrials);
                if ($placements === null) {
                    $groupLimited = $groupLimited || $trials <= 0;
                    $reason = match (true) {
                        $stopReason === 'stopped' => 'The search stopped before finding a slot for this package.',
                        $shouldStop() || $trials <= 0 => 'The search limit was reached before finding a slot for this package.',
                        $group['hasLab'] => 'No compatible slots were found for the complete lecture and lab package.',
                        default => 'No compatible room and time were found with the fixed section, instructor and room bookings.',
                    };
                    $outstanding += array_fill_keys(array_keys($parts), $reason);

                    continue;
                }
                foreach ($placements as $entry) {
                    $candidate['schedule'][$entry['day']][] = $entry;
                    $additions[] = $entry;
                }
            }
            $moved = $this->rebook($moving, $candidate, $days, $rooms, $labs, $shouldStop, $remainingTrials, $groupLimited);
            if ($moved === null) {
                // Keep the earlier validated choices if this alternative cannot retain every original part.
                break;
            }
            if (($additions || $moved) && ($invalid = $this->invalid($term, $state, $catalog, $additions, $moved))) {
                if ($moving) {
                    break;
                }
                foreach ($additions as $entry) {
                    $outstanding[$this->partKey($entry['cardId'], $entry['part'])] = $invalid;
                }
                $additions = [];
            }
            $operations = [
                ...array_values(array_map(fn (array $entry) => ['name' => 'move_placement',
                    'input' => ['bookingId' => $entry['id']] + Arr::only($entry, ['roomId', 'day', 'start'])], $moved)),
                ...array_map(fn (array $entry) => ['name' => 'place_part',
                    'input' => Arr::only($entry, ['cardId', 'part', 'roomId', 'day', 'start'])], $additions),
            ];
            $id = hash('sha256', json_encode([$term->id, $term->revision, $section, $movableBookingIds, $operations], JSON_THROW_ON_ERROR));
            $outstanding = array_map(fn (string $key) => $requested[$key] + ['reason' => $outstanding[$key]], array_keys($outstanding));
            $moves = array_map(fn (array $entry) => ['before' => $moving[$entry['id']]['before'], 'after' => $entry], array_values($moved));
            $finalScope = array_map(fn (array $entry) => $moved[$entry['id']] ?? $entry, array_values($fixedScope));
            $options[$id] ??= ['id' => $id, 'operations' => $operations, 'moves' => $moves, 'placed' => $alreadyPlaced + count($additions),
                'alreadyPlaced' => $alreadyPlaced, 'newlyPlaced' => count($additions), 'outstanding' => $outstanding,
                'score' => $this->score([...$finalScope, ...$additions])];
            if ($shouldStop(true)) {
                break;
            }
        }
        usort($options, fn (array $a, array $b) => [-$a['placed'], count($a['moves']), ...array_values($a['score']), $a['id']]
            <=> [-$b['placed'], count($b['moves']), ...array_values($b['score']), $b['id']]
        );

        return ['section' => $section, 'revision' => (int) $term->revision, 'requestedParts' => array_values($requested),
            'fixed' => array_values($fixedScope), 'unknownExternal' => $unknownExternal, 'movableBookingIds' => $movableBookingIds,
            'options' => $options, 'searchLimited' => $stopReason !== null || $groupLimited,
            'searchStopReason' => $stopReason ?? ($groupLimited ? 'package_limit' : null), 'evaluatedSlots' => self::SEARCH_TRIALS - $remainingTrials,
            'elapsedMs' => (int) ((hrtime(true) - $started) / 1_000_000)];
    }

    private function movableParts(array $ids, array $fixed, array $cards, array $state, array $catalog, array $rooms, array $instructors, bool $closed): array
    {
        if ($ids === []) {
            return [];
        }
        $entries = array_column($fixed, null, 'id');
        $byId = array_column($cards, null, 'id');
        $suspended = [];
        foreach ($state['suspensions'] as $suspension) {
            foreach ($suspension['placementIds'] as $id) {
                $suspended[$id] = true;
            }
        }
        $moving = [];
        foreach ($ids as $id) {
            $entry = is_string($id) ? ($entries[$id] ?? null) : null;
            abort_unless($entry && isset($rooms[$entry['roomId']]) && ! isset($moving[$id]), 422,
                'Choose eligible mapped class bookings from this term to move.');
            $card = $byId[$entry['cardId']];
            if ($reason = $this->unavailable($card, $closed, $state, $catalog, $rooms, $instructors)) {
                abort(422, $reason);
            }
            $part = $entry['part'];
            $moving[$id] = ['card' => $card, 'part' => $part, 'minutes' => $card['parts'][$part],
                'before' => $entry, 'fixedDay' => isset($suspended[$id]) ? $entry['day'] : null];
        }

        return $moving;
    }

    private function rebook(array $moving, array $occupied, array $days, array $rooms, array $labs,
        callable $stop, int &$remainingTrials, bool &$groupLimited): ?array
    {
        if ($moving === []) {
            return [];
        }
        $trials = self::GROUP_TRIALS;
        $rebooked = $this->placeGroup(array_values($moving), 0, $occupied, $days, $rooms, $labs, $stop, $trials, $remainingTrials);
        $groupLimited = $groupLimited || $trials <= 0;
        if ($rebooked === null) {
            return null;
        }

        return array_filter(array_column($rebooked, null, 'id'), fn (array $entry) => $entry !== $moving[$entry['id']]['before']);
    }

    private function placeGroup(array $parts, int $index, array $occupied, array $days, array $rooms, array $labs,
        callable $stop, int &$trials, int &$remainingTrials): ?array
    {
        if (! isset($parts[$index])) {
            return [];
        }
        $part = $parts[$index];
        $card = $part['card'];
        $before = $part['before'] ?? null;
        $display = $before ?? DraftRules::placementDisplay($card) + [
            'id' => "placement-{$card['id']}-{$part['part']}", 'cardId' => $card['id'], 'part' => $part['part'],
        ];
        foreach ($this->slots($part, $days, $rooms, $labs) as $slot) {
            if ($trials-- <= 0 || $stop()) {
                return null;
            }
            $remainingTrials--;
            $entry = array_replace($display, $slot);
            $day = $entry['day'];
            foreach (($occupied['schedule'][$day] ?? []) as $block) {
                if (PlacementConflicts::between($entry, $block) !== null) {
                    continue 2;
                }
            }
            $with = $occupied;
            $with['schedule'][$day][] = $entry;
            $rest = $this->placeGroup($parts, $index + 1, $with, $days, $rooms, $labs, $stop, $trials, $remainingTrials);
            if ($rest !== null) {
                return [$entry, ...$rest];
            }
        }

        return null;
    }

    private function slots(array $part, array $days, array $rooms, array $labs): iterable
    {
        ['card' => $card, 'minutes' => $minutes] = $part;
        $before = $part['before'] ?? null;
        // Honor an assigned room. For unbound parts, reserve laboratories for lab instruction when possible.
        $venues = isset($card['roomId']) ? array_intersect_key($rooms, [$card['roomId'] => true])
            : (empty($card['lab']) ? array_diff_key($rooms, $labs) + $labs : $labs);
        if ($before && isset($venues[$before['roomId']])) {
            $venues = [$before['roomId'] => $before['roomLabel']] + $venues;
        }
        if (isset($part['fixedDay'])) {
            $days = [$part['fixedDay']];
        }
        foreach ($days as $day) {
            for ($start = 7.0; $start + $minutes / 60 <= 19; $start += 0.5) {
                foreach ($venues as $roomId => $roomLabel) {
                    if ($before && $day === $before['day'] && $start == $before['start'] && $roomId === $before['roomId']) {
                        continue;
                    }
                    yield ['roomId' => $roomId, 'roomLabel' => $roomLabel, 'day' => $day, 'start' => $start, 'end' => $start + $minutes / 60];
                }
            }
        }
        if ($before) {
            yield Arr::only($before, ['roomId', 'roomLabel', 'day', 'start', 'end']);
        }
    }

    private function unavailable(array $card, bool $closed, array $state, array $catalog, array $rooms, array $instructors): ?string
    {
        $venue = $card['externalVenue'] ?? null;
        $name = ClassCatalog::key($card['instructor'] ?? '');
        $partner = $name !== '' && ! empty($card['externalSubject']) && empty($card['components']['faculty']);

        return match (true) {
            $venue && ! isset($rooms[$venue['id']]) => self::UNKNOWN_EXTERNAL,
            $closed => 'This term is closed.',
            $state['locked'] => 'Unlock the schedule before changing placements.',
            $state['externalLocked'] && $this->rules->external($card, $catalog) => 'Unlock external sources before placing this card.',
            ! empty($card['roomId']) && ! isset($rooms[$card['roomId']]) => 'Choose an available mapped room for this card.',
            (! isset($instructors[$name]) && ! $partner) || ! empty($card['standardTemplate']) => 'Assign an active instructor in this term before placing this card.',
            default => null,
        };
    }

    private function invalid(object $term, array $state, array $catalog, array $additions, array $moves): ?string
    {
        try {
            $existing = array_map(fn (array $entry) => $moves[$entry['id']] ?? $entry, $state['entries']);
            $validated = $this->rules->schedule(['cards' => $state['cards'], 'entries' => [...$existing, ...$additions]], $state, $catalog, $term);
            if ($validated['suspensions'] != $state['suspensions']) {
                return 'An unrelated class suspension needs review before this plan can be staged.';
            }
        } catch (ValidationException $error) {
            return $error->validator->errors()->first();
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 422) {
                throw $error;
            }

            return $error->getMessage();
        }

        return null;
    }

    private function score(array $entries): array
    {
        $days = [];
        foreach ($entries as $entry) {
            if ($entry['mode'] === 'schedule') {
                $days[$this->section($entry)][$entry['day']][] = $entry;
            }
        }
        $gaps = $roomChanges = 0;
        foreach ($days as $week) {
            foreach ($week as $blocks) {
                usort($blocks, fn (array $a, array $b) => [$a['start'], $a['end'], $a['id']] <=> [$b['start'], $b['end'], $b['id']]);
                $previous = null;
                foreach ($blocks as $block) {
                    if ($previous !== null && $block['start'] >= $previous['end']) {
                        $gaps += (int) round(($block['start'] - $previous['end']) * 60);
                        $roomChanges += (int) ($block['roomId'] !== $previous['roomId']);
                    }
                    if ($previous === null || $previous['end'] <= $block['end']) {
                        $previous = $block;
                    }
                }
            }
        }

        return compact('gaps', 'roomChanges');
    }

    private function section(array $card): string
    {
        return $card['lab']['baseSection'] ?? $card['section'] ?? '';
    }

    private function partKey(string $id, int $part): string
    {
        return "$id:$part";
    }
}
