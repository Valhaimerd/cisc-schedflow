<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;
use App\Scheduling\DraftRules;
use App\Scheduling\PlacementConflicts;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

class BookingOperations
{
    private const SLOT = ['roomId', 'day', 'start', 'end', 'date'];

    public function __construct(private ClassCatalog $catalog, private DraftRules $rules) {}

    public function apply(object $term, array $state, string $name, array $input): array
    {
        $this->validate($name, $input);
        $before = array_column($state['entries'], null, 'id');
        $entries = $before;
        $changed = [];
        switch ($name) {
            case 'place_part':
                $card = array_column($state['cards'], null, 'id')[$input['cardId']] ?? null;
                abort_unless($card && isset($card['parts'][(int) $input['part']]), 422, 'Choose an existing card part in this term.');
                $part = (int) $input['part'];
                $id = "placement-{$card['id']}-$part";
                abort_if(isset($before[$id]), 422, 'This card part already has a booking.');
                $entries[$id] = ['id' => $id] + $this->slot($input, $card['mode']);
                $changed[$id] = true;
                break;
            case 'move_placement':
                $booking = $this->booking($before, $input['bookingId']);
                if (array_key_exists('date', $input) && ! array_key_exists('day', $input)) {
                    unset($booking['day']);
                }
                $entries[$booking['id']] = $this->slot(array_replace($booking, Arr::except($input, 'bookingId')), $booking['mode']);
                $changed[$booking['id']] = true;
                break;
            case 'unplace':
                $booking = $this->booking($before, $input['bookingId']);
                unset($entries[$booking['id']]);
                break;
            case 'swap_bookings':
                $first = $this->booking($before, $input['firstId']);
                $second = $this->booking($before, $input['secondId']);
                abort_if($first['mode'] !== $second['mode'], 422, 'Choose two bookings from the same schedule.');
                $fields = ['day', 'date', 'start'];
                if ($input['venues']) {
                    $fields[] = 'roomId';
                }
                foreach ([[$first, $second], [$second, $first]] as [$moving, $target]) {
                    $entries[$moving['id']] = $this->slot(array_replace($moving, Arr::only($target, $fields)), $moving['mode']);
                    $changed[$moving['id']] = true;
                }
                break;
        }

        return $this->validated($term, $state, $entries, $before, $changed, $name === 'unplace' ? $input['bookingId'] : null);
    }

    public function applyPlan(object $term, array $state, array $operations, array $parts, array $movable): array
    {
        $before = array_column($state['entries'], null, 'id');
        $entries = $before;
        $cards = array_column($state['cards'], null, 'id');
        $requested = [];
        foreach ($parts as $part) {
            $requested[$part['cardId']][$part['part']] = true;
        }
        abort_unless($operations && count($operations) <= array_sum(array_map(count(...), $requested)),
            422, 'Choose a plan with changes inside its requested scope.');
        $catalog = $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []);
        $active = array_fill_keys(array_map(ClassCatalog::key(...), $catalog['instructors']), true);
        $rooms = $this->catalog->rooms();
        $changed = $newPackages = [];
        foreach ($operations as ['name' => $name, 'input' => $input]) {
            abort_unless(in_array($name, ['place_part', 'move_placement'], true), 422, 'The selected plan includes an unsupported change.');
            $this->validate($name, $input);
            $moving = $name === 'move_placement';
            if ($moving) {
                $id = $input['bookingId'];
                $original = $this->booking($before, $id);
                abort_unless(in_array($id, $movable, true), 422, 'The plan would move a fixed booking.');
                abort_unless(isset($rooms[$original['roomId']]), 422, 'The plan would move an off-map commitment.');
                $slot = array_replace($original, Arr::except($input, 'bookingId'));
            } else {
                $id = "placement-{$input['cardId']}-{$input['part']}";
                abort_if(isset($before[$id]), 422, 'A selected card part already has a booking.');
                $slot = ['id' => $id] + $input;
            }
            $card = $cards[$slot['cardId']] ?? null;
            abort_unless($card && $card['mode'] === 'schedule' && isset($requested[$card['id']][$slot['part']])
                && ! isset($changed[$id]) && isset($rooms[$slot['roomId']]), 422, 'The selected plan includes a booking outside its class scope.');
            $instructor = ClassCatalog::key($card['instructor'] ?? '');
            $partner = $instructor !== '' && ! empty($card['externalSubject']) && empty($card['components']['faculty']);
            abort_unless((isset($active[$instructor]) || $partner) && empty($card['standardTemplate']), 422,
                'A class in the plan needs an active instructor. Ask for new options.');
            $entries[$id] = $this->slot($slot, 'schedule');
            $changed[$id] = true;
            if (! $moving) {
                $newPackages[$card['lab']['lectureId'] ?? $card['id']] = true;
            }
        }
        $candidate = $this->validated($term, $state, $entries, $before, $changed, null, $catalog);
        $placed = [];
        foreach ($candidate['entries'] as $entry) {
            $placed[$entry['cardId']][$entry['part']] = true;
        }
        foreach (DraftRules::incompleteClassPackages($cards, $placed) as $lecture) {
            abort_if(isset($newPackages[$lecture['lab']['lectureId'] ?? $lecture['id']]), 422,
                'The selected plan leaves a lecture or required lab package incomplete.');
        }

        return $candidate;
    }

    private function validated(object $term, array $state, array $entries, array $before, array $changed,
        ?string $removedBooking, ?array $catalog = null): array
    {
        $validated = $this->rules->schedule(['cards' => $state['cards'], 'entries' => array_values($entries)], $state,
            $catalog ?? $this->catalog->forTerm($term, $state['setup'], $state['subjectEffects'] ?? []), $term);
        abort_unless($validated['suspensions'] == $this->suspensions($state['suspensions'], $removedBooking),
            422, 'An unrelated class suspension needs review before this change.');
        $validated['cards'] = $state['cards'];
        $validated['entries'] = array_map(function (array $entry) use ($before, $changed): array {
            $old = $before[$entry['id']] ?? null;
            if ($old === null) {
                return $entry;
            }
            if (! isset($changed[$entry['id']])) {
                return $old;
            }
            $slot = Arr::only($entry, self::SLOT);
            if ($entry['roomId'] !== $old['roomId']) {
                $slot['roomLabel'] = $entry['roomLabel'];
            }

            return array_replace($old, $slot);
        }, $validated['entries']);

        return $validated;
    }

    private function suspensions(array $current, ?string $removedBooking): array
    {
        if ($removedBooking === null) {
            return $current;
        }
        $expected = [];
        foreach ($current as $suspension) {
            if (in_array($removedBooking, $suspension['placementIds'], true)) {
                $suspension['placementIds'] = array_values(array_diff($suspension['placementIds'], [$removedBooking]));
                if ($suspension['placementIds'] === []) {
                    continue;
                }
            }
            $expected[] = $suspension;
        }

        return $expected;
    }

    private function booking(array $entries, string $id): array
    {
        return $entries[$id] ?? abort(422, 'Choose an existing booking in this term.');
    }

    private function slot(array $input, string $mode): array
    {
        $slot = Arr::only($input, ['id', 'cardId', 'part', 'roomId', 'day', 'start', 'date']);
        if ($mode === 'exam') {
            $day = PlacementConflicts::weekdayForDate($slot['date'] ?? null);
            abort_if($day === null || (isset($slot['day']) && (int) $slot['day'] !== $day), 422, 'Choose a date and matching weekday for the assessment.');
            $slot['day'] = $day;
        } else {
            abort_if(isset($slot['date']), 422, 'Class placements repeat weekly and do not take an assessment date.');
            abort_unless(isset($slot['day']), 422, 'Choose a weekday for the class.');
        }

        return $slot;
    }

    private function validate(string $name, array $input): void
    {
        $key = 'required|string|max:190';
        $optionalSlot = ['booking.roomId' => 'sometimes|required|string|max:180', 'booking.start' => 'sometimes|required|numeric|between:7,18.5',
            'booking.day' => 'sometimes|required|integer|between:0,6', 'booking.date' => 'sometimes|required|date_format:Y-m-d'];
        $rules = match ($name) {
            'place_part' => ['booking' => 'required|array:cardId,part,roomId,start,day,date', 'booking.cardId' => 'required|string|max:160',
                'booking.part' => 'required|integer|between:0,2', 'booking.roomId' => 'required|string|max:180',
                'booking.start' => 'required|numeric|between:7,18.5'] + $optionalSlot,
            'move_placement' => ['booking' => 'required|array:bookingId,roomId,start,day,date', 'booking.bookingId' => $key] + $optionalSlot,
            'unplace' => ['booking' => 'required|array:bookingId', 'booking.bookingId' => $key],
            'swap_bookings' => ['booking' => 'required|array:firstId,secondId,venues', 'booking.firstId' => $key,
                'booking.secondId' => $key.'|different:booking.firstId', 'booking.venues' => 'required|boolean'],
            default => abort(422, 'This booking action is unavailable.'),
        };
        Validator::make(['booking' => $input], $rules)->validate();
    }
}
