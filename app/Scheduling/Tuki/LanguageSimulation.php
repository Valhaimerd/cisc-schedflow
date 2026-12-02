<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;
use App\Scheduling\PlacementConflicts;
use App\Scheduling\TransferData;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class LanguageSimulation
{
    public function __construct(private ClassCatalog $catalog) {}

    public function evaluate(array $snapshot, array $intent, ?string $selection): array
    {
        $liveClass = $snapshot['view'] === 'draft' && isset($snapshot['draftState']['setup'], $snapshot['termRecord']->ends_on);
        if ($liveClass && isset($intent['confirmedPlacement']) && empty($intent['clarify'])) {
            $command = $intent['confirmedPlacement'];

            return isset($command['operations'])
                ? $this->assessmentPlacement($snapshot, $intent, $command)
                : $this->classPlacement($snapshot, $intent, $command);
        }

        $rows = [];
        $cards = array_column($snapshot['cards'], null, 'id');
        foreach ($snapshot['entries'] as $entry) {
            $cardId = $snapshot['view'] === 'published' ? $entry['id'] : ($entry['cardId'] ?? null);
            if ($card = $cards[$cardId] ?? null) {
                $rows[] = ['cardId' => $cardId, 'requiredRoomId' => $card['roomId'] ?? null] + $entry + $card;
            }
        }
        if ($liveClass && empty($intent['bulk'])) {
            $placed = [];
            foreach ($rows as $row) {
                $placed[$row['cardId']][$row['part']] = true;
            }
            foreach ($cards as $cardId => $card) {
                foreach (array_diff_key($card['parts'], $placed[$cardId] ?? []) as $part => $minutes) {
                    $rows[] = ['id' => "placement-$cardId-$part", 'cardId' => $cardId, 'part' => $part,
                        'unplaced' => true, 'requiredRoomId' => $card['roomId'] ?? null] + $card;
                }
            }
        }
        $selected = array_values(array_filter($rows, fn ($row) => $row['cardId'] === $selection));
        $code = ReadTools::codeKey($intent['code'] ?? '');
        $section = ReadTools::codeKey($intent['section'] ?? '');
        $component = $intent['component'] ?? null;
        $labGroup = $intent['labGroup'] ?? null;
        $excluded = array_map(ReadTools::codeKey(...), $intent['excludeCodes'] ?? []);
        $matches = array_values(array_filter($rows, fn ($row) => $this->matchesSection($row, $section)
            && $this->matchesComponent($row, $component)
            && $this->matchesLabGroup($row, $labGroup)
            && (! isset($intent['part']) || ($row['part'] ?? 0) === $intent['part'])
            && ($code === '' || $this->courseCode($row) === $code)
            && ! in_array($this->courseCode($row), $excluded, true)
        ));

        if ($issue = $intent['clarify'] ?? null) {
            $reason = match ($issue) {
                'section-or-group' => 'unconfirmed_section',
                'meridiem', 'time' => 'missing_time',
                'room' => 'unconfirmed_room',
                'remove-or-unplace' => 'remove_scope',
                default => $issue,
            };

            $options = $issue === 'section-or-group' ? $this->dictatedOptions($rows, $intent['asTyped'] ?? '') : [];

            return $this->result('clarify', $reason, options: $options);
        }
        if ($code !== '' && ! array_filter($rows, fn ($row) => $this->courseCode($row) === $code)) {
            $eligible = array_filter($rows, fn ($row) => $this->matchesSection($row, $section)
                && $this->matchesComponent($row, $component) && $this->matchesLabGroup($row, $labGroup));
            $similar = array_filter($eligible, fn ($row) => $this->transposedCode($code, $this->courseCode($row)));
            if (! $similar) {
                $similar = array_filter($eligible, fn ($row) => levenshtein($code, $this->courseCode($row)) === 1);
            }

            return $this->result('clarify', 'unconfirmed_code', options: $similar);
        }
        if (! empty($intent['bulk']) || $intent['intent'] === 'batch_move') {
            $scopedCodes = array_map($this->courseCode(...),
                array_filter($rows, fn ($row) => $this->matchesSection($row, $section)
                    && $this->matchesComponent($row, $component) && $this->matchesLabGroup($row, $labGroup)));
            if (array_diff($excluded, $scopedCodes)) {
                return $this->result('clarify', 'unconfirmed_code');
            }
            if ($section === '' || ! $matches) {
                return $this->result('clarify', $section === '' ? 'unconfirmed_section' : 'missing_booking');
            }
            if (! empty($intent['date']) && array_filter($matches, fn ($row) => $row['mode'] === 'schedule')) {
                return $this->result('clarify', 'one-day-scope');
            }
            if ($snapshot['view'] !== 'draft') {
                return $this->result('blocked', 'published_scope');
            }
            if (($snapshot['calendarConfirmed'] ?? null) === false && in_array('exam', array_column($matches, 'mode'), true)) {
                return $this->result('blocked', 'unconfirmed_calendar');
            }

            return $this->result('simulated', 'bulk_scope', [
                'bookingIds' => array_column($matches, 'id'), 'section' => $intent['section'], 'component' => $component,
                'excludeCodes' => $intent['excludeCodes'] ?? [], 'period' => $intent['period'] ?? null,
            ]);
        }
        if ($booking = $intent['resolvedBookingId'] ?? null) {
            $matches = array_values(array_filter($matches, fn ($row) => $row['id'] === $booking));
        } elseif ($selection !== null) {
            $compatible = array_values(array_filter($matches, fn ($row) => $row['cardId'] === $selection));
            if (! $compatible) {
                return $this->result('clarify', $selected ? 'selection_mismatch' : 'missing_booking', options: $matches);
            }
            $matches = $compatible;
        } elseif (! $code && ! $section && ! $component) {
            return $this->result('clarify', 'select_booking', options: $matches);
        }
        if (count($matches) !== 1) {
            return $this->result('clarify', $matches ? 'select_booking' : 'missing_booking', options: $matches);
        }

        $booking = $matches[0];
        if ($liveClass && $booking['mode'] === 'schedule') {
            $command = $this->classCommand($booking, $intent);

            return is_array($command)
                ? $this->classPlacement($snapshot, $intent, $command)
                : $this->result('clarify', $command);
        }

        if ($liveClass && $booking['mode'] === 'exam') {
            return $this->assessmentSlot($snapshot, $intent, $booking);
        }

        return $this->slot($rows, $booking, $intent, $snapshot);
    }

    private function assessmentSlot(array $snapshot, array $intent, array $booking): array
    {
        if (! $snapshot['calendarConfirmed']) {
            return $this->result('blocked', 'unconfirmed_calendar');
        }
        $date = $intent['date'] ?? $booking['date'] ?? null;
        $day = PlacementConflicts::weekdayForDate($date);
        if ($day === null || (isset($intent['day']) && $intent['day'] !== $day)) {
            return $this->result('clarify', 'invalid_date');
        }
        $start = $intent['start'] ?? $booking['start'] ?? null;
        if ($start === null) {
            return $this->result('clarify', 'missing_time');
        }
        $rooms = $this->catalog->rooms();
        $venue = $booking['examVenue'] ?? null;
        if ($venue) {
            $rooms[$venue['id']] = $venue['name'];
        }
        $roomId = isset($intent['room'])
            ? array_search(ClassCatalog::key($intent['room']), array_map(ClassCatalog::key(...), $rooms), true)
            : ($booking['roomId'] ?? $venue['id'] ?? null);
        if (! $roomId) {
            return $this->result('clarify', 'unconfirmed_room');
        }
        if ((! empty($intent['sameRoom']) && $roomId !== ($booking['roomId'] ?? null))
            || (! empty($intent['sameTime']) && $start != ($booking['start'] ?? null))) {
            return $this->result('clarify', 'invalid_slot');
        }
        $slot = compact('date', 'start', 'roomId');
        $operation = empty($booking['unplaced'])
            ? ['name' => 'move_placement', 'input' => $slot + ['bookingId' => $booking['id']]]
            : ['name' => 'place_part', 'input' => $slot + ['cardId' => $booking['cardId'], 'part' => $booking['part']]];

        return $this->assessmentPlacement($snapshot, $intent, ['operations' => [$operation]]);
    }

    private function assessmentPlacement(array $snapshot, array $intent, array $command): array
    {
        try {
            $preview = app(ProposalOperations::class)->simulate($snapshot['termRecord'], $snapshot['draftState'], $command);
        } catch (ValidationException $error) {
            return $this->result('blocked', 'placement_blocked') + ['blockedReason' => $error->validator->errors()->first()];
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 422) {
                throw $error;
            }

            return $this->result('blocked', 'placement_blocked') + ['blockedReason' => $error->getMessage()];
        }
        $input = $command['operations'][0]['input'];
        $id = $input['bookingId'] ?? "placement-{$input['cardId']}-{$input['part']}";
        $before = array_column($snapshot['entries'], null, 'id')[$id] ?? null;
        $after = array_column($preview['state']['entries'], null, 'id')[$id];
        $check = $intent['operation'] === 'feasibility' || ! empty($intent['prohibitMove']);
        $unchanged = $preview['status'] === 'unchanged';
        $result = $this->result('simulated', $check ? 'slot_checked' : ($unchanged ? 'same_slot' : 'move_preview'),
            ['bookingId' => $id] + Arr::only($after, ['cardId', 'date', 'part', 'roomId', 'roomLabel', 'day', 'start', 'end']))
            + ['before' => $before, 'after' => $after];

        return $unchanged ? $result : $result + ['placementCommand' => $command];
    }

    private function classCommand(array $booking, array $intent): array|string
    {
        if (isset($intent['date'])) {
            return 'one-day-scope';
        }
        $day = $intent['day'] ?? $booking['day'] ?? null;
        $start = $intent['start'] ?? $booking['start'] ?? null;
        if ($day === null || $start === null) {
            return $day === null ? 'weekday' : 'missing_time';
        }
        if ($start < 7 || $start > 18.5 || fmod($start, 0.5) !== 0.0) {
            return 'invalid_slot';
        }

        $external = $booking['externalVenue'] ?? null;
        $rooms = $this->catalog->rooms();
        $externalId = $external['id'] ?? null;
        if ($externalId && ! isset($rooms[$externalId])) {
            $rooms[$externalId] = $external['name'];
        }
        $room = $intent['room'] ?? null;
        $roomId = $room
            ? array_search(ClassCatalog::key($room), array_map(ClassCatalog::key(...), $rooms), true)
            : ($booking['roomId'] ?? $externalId);
        if (! $roomId) {
            return 'unconfirmed_room';
        }
        if (! empty($intent['sameRoom']) && isset($booking['roomId']) && $booking['roomId'] !== $roomId) {
            return 'required_room';
        }
        if (! empty($intent['sameTime']) && isset($booking['start']) && $booking['start'] != $start) {
            return 'missing_time';
        }

        return ['cardId' => $booking['cardId'], 'part' => $booking['part'], 'bookingId' => empty($booking['unplaced']) ? $booking['id'] : null,
            'roomId' => $roomId, 'day' => $day, 'start' => $start,
            'fixedRoom' => ($intent['fixedRoom'] ?? false) || $room === null, 'fixedTime' => $intent['fixedTime'] ?? false];
    }

    private function classPlacement(array $snapshot, array $intent, array $command): array
    {
        $preview = app(ClassPlacement::class)->simulate($snapshot['termRecord'], $snapshot['draftState'], $command);
        if ($preview['status'] === 'blocked') {
            $options = array_map(function (array $option) {
                $slot = $option['after'];

                return ['label' => implode(' · ', [$slot['label'], $slot['section'], ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$slot['day']],
                    TransferData::displayTime($slot['start']).'–'.TransferData::displayTime($slot['end']), $slot['roomLabel']]),
                    'command' => $option['command']];
            }, $preview['options']);

            return $this->result('blocked', 'placement_blocked') + ['blockedReason' => $preview['reason'], 'placementOptions' => $options];
        }
        $after = $preview['after'];
        $args = ['bookingId' => $after['id'], 'label' => $this->label($after)]
            + Arr::only($after, ['cardId', 'part', 'roomId', 'roomLabel', 'day', 'start', 'end']);
        $check = $intent['operation'] === 'feasibility' || ! empty($intent['prohibitMove']);
        $unchanged = $preview['status'] === 'unchanged';
        $result = $this->result('simulated', $check ? 'slot_checked' : ($unchanged ? 'same_slot' : 'move_preview'), $args)
            + ['before' => $preview['before'], 'after' => $after];
        if (! $unchanged) {
            $result['placementCommand'] = $preview['command'];
        }

        return $result;
    }

    private function matchesSection(array $entry, string $section): bool
    {
        return $section === '' || ReadTools::codeKey($entry['section']) === $section
            || ReadTools::codeKey($entry['lab']['baseSection'] ?? '') === $section;
    }

    private function matchesLabGroup(array $entry, ?string $group): bool
    {
        $base = $entry['lab']['baseSection'] ?? null;

        return $group === null || ($base !== null && ReadTools::codeKey($entry['section']) === ReadTools::codeKey($base.$group));
    }

    private function courseCode(array $entry): string
    {
        $label = $entry['label'];
        // The builder adds a display suffix for the group while sharing the same lab code.
        if (! empty($entry['lab'])) {
            $label = preg_replace('/\s+lab[xy]$/i', '', $label) ?? $label;
        }

        return ReadTools::codeKey($label);
    }

    private function matchesComponent(array $entry, ?string $component): bool
    {
        if ($component === null) {
            return true;
        }
        if ($entry['mode'] === 'exam') {
            return $component === 'assessment' || ($component === 'quiz' && strcasecmp($entry['assessmentType'] ?? '', 'Quiz') === 0);
        }

        return $component === (empty($entry['lab']) ? 'lecture' : 'lab');
    }

    private function dictatedOptions(array $rows, string $words): array
    {
        if (! preg_match('/^(one|two|three|four)\s+([a-z])$/i', trim($words), $match)) {
            return [];
        }
        $year = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4][strtolower($match[1])];
        $suffix = $year.strtoupper($match[2]);

        return array_filter($rows, fn ($row) => preg_match('/(?:^|\s)'.$suffix.'[xy]?$/i', $row['section'])
            || strcasecmp($row['lab']['groupId'] ?? '', $suffix) === 0);
    }

    private function transposedCode(string $given, string $actual): bool
    {
        // Prefer an adjacent transposition. A suggestion never selects the card.
        if (strlen($given) === strlen($actual)) {
            for ($i = 1; $i < strlen($given); $i++) {
                $swap = $given;
                $swap[$i] = $given[$i - 1];
                $swap[$i - 1] = $given[$i];
                if ($swap === $actual) {
                    return true;
                }
            }
        }

        return false;
    }

    private function slot(array $rows, array $booking, array $intent, array $snapshot): array
    {
        if ($snapshot['view'] !== 'draft') {
            return $this->result('blocked', 'published_scope');
        }
        if ($booking['mode'] === 'exam' && ($snapshot['calendarConfirmed'] ?? null) === false) {
            return $this->result('blocked', 'unconfirmed_calendar');
        }
        $date = $intent['date'] ?? $booking['date'] ?? null;
        $day = $intent['day'] ?? $booking['day'];
        if ($date && $booking['mode'] === 'exam') {
            $weekday = PlacementConflicts::weekdayForDate($date);
            if ($weekday === null || (isset($intent['day']) && $weekday !== $intent['day'])) {
                return $this->result('clarify', 'invalid_slot');
            }
            $day = $weekday;
        }
        if (($intent['date'] ?? null) && $booking['mode'] === 'schedule') {
            return $this->result('clarify', 'one-day-scope');
        }
        $roomId = $booking['roomId'];
        $roomLabel = $booking['roomLabel'] ?? $roomId;
        if ($room = $intent['room'] ?? null) {
            $rooms = $this->catalog->rooms();
            $rooms[$roomId] = $roomLabel;
            $roomId = array_search(ClassCatalog::key($room), array_map(ClassCatalog::key(...), $rooms), true);
            if ($roomId === false) {
                return $this->result('clarify', 'unconfirmed_room');
            }
            $roomLabel = $rooms[$roomId];
            $external = $booking['externalVenue']['id'] ?? $booking['examVenue']['id'] ?? null;
            if (($external && ! isset($this->catalog->rooms()[$external]) && $external !== $roomId)
                || ($booking['requiredRoomId'] && $booking['requiredRoomId'] !== $roomId)) {
                return $this->result('blocked', 'required_room');
            }
        }
        $start = $intent['start'] ?? $booking['start'];
        $end = $start + ($booking['end'] - $booking['start']);
        if ($start < 7 || $end > 19 || $end <= $start || fmod($start, 0.5) !== 0.0 || $day < 0 || $day > 6) {
            return $this->result('blocked', 'invalid_slot');
        }
        $replacement = array_replace($booking, compact('roomId', 'roomLabel', 'day', 'start', 'end', 'date'));
        $arguments = ['bookingId' => $booking['id'], 'cardId' => $booking['cardId'],
            'part' => $booking['part'] ?? 0, 'label' => $this->label($booking)] + compact('roomId', 'roomLabel', 'day', 'start', 'end');
        if ($date !== null) {
            $arguments['date'] = $date;
        }
        try {
            foreach ($rows as $row) {
                if ($row['id'] !== $booking['id']) {
                    PlacementConflicts::check([$row, $replacement]);
                }
            }
        } catch (HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 422) {
                throw $e;
            }

            return $this->result('blocked', 'conflict', $arguments);
        }

        return $this->result('simulated', ($intent['operation'] ?? $intent['intent']) === 'feasibility' || ! empty($intent['prohibitMove']) ? 'slot_checked' : 'move_preview', $arguments);
    }

    private function label(array $row): string
    {
        $part = isset($row['part']) && (count($row['parts'] ?? []) > 1 || ! empty($row['unplaced'])) ? 'Part '.($row['part'] + 1) : null;

        return implode(' · ', array_filter([$row['label'], $row['section'], $row['subject'], ! empty($row['lab']) ? 'Lab' : null,
            $part, $row['date'] ?? (isset($row['day']) ? ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$row['day']] : null),
            isset($row['start']) ? TransferData::displayTime($row['start']) : null, $row['roomLabel'] ?? $row['roomId'] ?? null]));
    }

    private function result(string $status, string $reason, array $arguments = [], array $options = []): array
    {
        $options = array_values(array_map(fn ($row) => ['bookingId' => $row['id'], 'cardId' => $row['cardId'], 'label' => $this->label($row)], array_slice($options, 0, 12)));

        return compact('status', 'reason', 'arguments', 'options');
    }
}
