<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\TransferData;

class LanguageAnswer
{
    public function __construct(
        private SchedulingUtterance $parser,
        private LanguageSimulation $simulation,
        private PilotProvider $pilot,
        private LanguageFollowUp $followUp,
        private LanguageCalendar $calendar,
        private PendingReviewState $pending,
    ) {}

    public function answer(string $owner, array $snapshot, string $question, ?string $selection, array $memory): ?array
    {
        $previousReason = $memory['previous']['metadata']['interpretation']['reason'] ?? null;
        $intent = $this->parser->parse($question, $memory['languagePreference'] ?? null, $previousReason);
        if ($intent === null) {
            return null;
        }
        if ($this->pending->exists($owner) && ! in_array($intent['operation'], ['language', 'feasibility'], true)) {
            $intent['intent'] = 'pending_decision';

            return $this->response($snapshot, $intent, $this->unresolved('review-pending', 'blocked'), $selection, null);
        }
        $intent = $this->followUp->resolve($intent, $snapshot, $selection, $memory);
        $intent = $this->calendar->resolve($snapshot, $intent, $memory['sentAt']);
        $classification = $this->pilot->classify($owner, $snapshot['termId'], $question);
        $result = match (true) {
            $classification !== null && $classification['intent'] !== $intent['intent'] => $this->unresolved('confirm_intent'),
            $intent['intent'] === 'language' => $this->unresolved('language', 'acknowledged'),
            $intent['intent'] === 'cancel' => $this->unresolved('cancelled', 'acknowledged'),
            default => $this->simulation->evaluate($snapshot, $intent, $selection),
        };

        return $this->response($snapshot, $intent, $result, $selection, $classification);
    }

    private function unresolved(string $reason, string $status = 'clarify'): array
    {
        return ['status' => $status, 'reason' => $reason, 'options' => [], 'arguments' => []];
    }

    private function response(array $snapshot, array $intent, array $result, ?string $selection, ?array $classification): array
    {
        $language = $intent['language'];
        $index = ['en' => 0, 'fil' => 1, 'mix' => 2][$language];
        $phrases = [
            'slot_checked' => ['No overlapping booking was found for this time.', 'Walang kasabay na booking sa oras na ito.', 'Walang conflict sa slot na ito.'],
            'move_preview' => ['Preview of the requested placement. The schedule is unchanged.', 'Ito ang hinihinging puwesto. Walang binago sa iskedyul.', 'Ito ang placement preview. Walang binago sa schedule.'],
            'same_slot' => ['The class already occupies that slot.', 'Nasa puwestong iyon na ang klase.', 'Nasa slot na iyon ang class.'],
            'placement_blocked' => ['That placement is blocked.', 'Hindi puwede sa puwestong iyon.', 'Blocked ang placement sa slot na iyon.'],
            'bulk_scope' => ['These bookings match the request.', 'Ito ang mga booking na sakop ng kahilingan.', 'Ito ang bookings na kasama sa request.'],
            'selection_mismatch' => ['Which booking did you mean? The selection and the message differ.', 'Aling booking ang tinutukoy mo? Magkaiba ang pinili mo at ang nasa mensahe.', 'Aling booking? Magkaiba ang selection at ang request.'],
            'unconfirmed_code' => ['Which subject code did you mean?', 'Anong eksaktong kodigo ng asignatura ang tinutukoy mo?', 'Anong subject code ang ibig mong sabihin?'],
            'unconfirmed_section' => ['Which section or lab group did you mean?', 'Aling seksiyon o pangkat sa laboratoryo ang tinutukoy mo?', 'Aling section o lab group ang ibig mong sabihin?'],
            'unconfirmed_room' => ['Which room did you mean?', 'Aling silid ang tinutukoy mo?', 'Aling room ang gusto mo?'],
            'missing_time' => ['What time, including AM or PM?', 'Anong oras, umaga ba o hapon?', 'Anong time, AM o PM?'],
            'remove_scope' => ['Unplace the booking or remove the card?', 'Alisin ang booking sa iskedyul o burahin ang card?', 'I-unplace ang booking o i-remove ang card?'],
            'invalid_slot' => ['That time falls outside the scheduling grid.', 'Labas sa oras ng iskedyul ang napiling puwesto.', 'Labas sa schedule grid ang slot na iyon.'],
            'conflict' => ['A booking conflicts with that slot.', 'May kasabay na booking sa oras na iyon.', 'May booking conflict sa slot na iyon.'],
            'published_scope' => ['Open the private draft to check the complete booking details.', 'Buksan ang pribadong draft para masuri ang booking.', 'Buksan ang private draft para ma-check ang booking.'],
            'missing_booking' => ['No matching booking was found in this view.', 'Walang nakitang katugmang booking dito.', 'Walang matching booking sa view na ito.'],
            'confirm_intent' => ['Check availability or preview a move?', 'Suriin ang oras o ipakita ang paglipat?', 'I-check ang slot o i-preview ang move?'],
            'stale-options' => ['Please name the booking again so I can check the current list.', 'Banggitin muli ang booking para masuri ko ang kasalukuyang listahan.', 'Pakibigay ulit ang booking para ma-check ang current list.'],
            'review-pending' => ['Choose Approve or Decline for the pending proposal first. I can still answer questions.', 'Piliin muna ang Approve o Decline para sa nakabinbing mungkahi. Maaari pa rin akong sumagot sa mga tanong.', 'Piliin muna ang Approve o Decline sa pending proposal. Puwede ka pa ring magtanong.'],
            'cancelled' => ['Preview dismissed.', 'Isinara na ang mungkahi.', 'Dismissed na ang preview.'],
            'invalid_date' => ['Which calendar date did you mean?', 'Anong petsa ang tinutukoy mo?', 'Aling date ang gusto mo?'],
            'outside_term' => ['Choose a date within the selected semester.', 'Pumili ng petsa sa loob ng napiling semestre.', 'Pumili ng date sa selected semester.'],
            'unconfirmed_calendar' => ['Confirm the semester calendar before scheduling an assessment.', 'Kumpirmahin muna ang kalendaryo ng semestre bago magtakda ng pagsusulit.', 'I-confirm muna ang semester calendar bago mag-schedule ng assessment.'],
            'required_room' => ['This card requires its assigned venue.', 'Kailangang gamitin ang nakatalagang lugar para sa card na ito.', 'Kailangan ng card na ito ang assigned venue nito.'],
            'one-day-scope' => ['This class repeats weekly. Did you mean one occurrence or the recurring class?', 'Lingguhan ang klaseng ito. Isang pagkikita lang ba o ang lingguhang klase?', 'Weekly ang class na ito. One occurrence lang ba o ang recurring class?'],
            'weekday' => ['Which day should I check?', 'Aling araw ang susuriin ko?', 'Anong day ang i-check ko?'],
            'language' => ['I’ll reply in English.', 'Sa Filipino ako sasagot.', 'Magre-reply ako sa Taglish.'],
        ];
        $lines = [($phrases[$result['reason']] ?? ['Which booking did you mean?', 'Aling booking ang tinutukoy mo?', 'Aling booking ang ibig mong sabihin?'])[$index]];
        if ($result['reason'] === 'unconfirmed_code' && ($code = $intent['asTyped'] ?? $intent['code'] ?? null)) {
            $lines[] = ['You entered ', 'Inilagay mo ang ', 'Ang na-type mo ay '][$index].'“'.$code.'”.';
        }
        $args = $result['arguments'] ?? [];
        if (isset($args['bookingId'])) {
            $entry = $result['after'] ?? collect($snapshot['entries'])->firstWhere('id', $args['bookingId']);
            $weekdays = $language === 'fil' ? ['Lunes', 'Martes', 'Miyerkules', 'Huwebes', 'Biyernes', 'Sabado', 'Linggo'] : ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
            $lines[] = implode(' · ', array_filter([$entry['label'] ?? null, $entry['section'] ?? null, $args['roomLabel'] ?? null,
                $args['date'] ?? null, $weekdays[$args['day'] ?? -1] ?? null, isset($args['start'],$args['end']) ? TransferData::displayTime($args['start']).'–'.TransferData::displayTime($args['end']) : null]));
        }
        if (isset($result['blockedReason'])) {
            $lines[] = $result['blockedReason'];
        }
        foreach ($result['placementOptions'] ?? $result['options'] ?? [] as $n => $option) {
            $lines[] = ($n + 1).'. '.$option['label'];
        }
        if ($intent['excludeCodes'] ?? []) {
            $lines[] = ['Excluding ', 'Maliban sa ', 'Excluded ang '][$index].implode(', ', $intent['excludeCodes']);
        }
        $resolved = array_merge($intent, $result);
        $resolved['requestedIntent'] = $intent['intent'];
        $resolved['explicitStage'] = isset($result['placementCommand']) && $intent['explicitStage'] && empty($intent['prohibitMove']);
        $resolved['requiresExplicitPlacement'] = isset($result['placementCommand']) && ! $resolved['explicitStage'];
        if ($result['status'] === 'clarify') {
            $resolved['intent'] = 'clarify';
        }
        $ids = $args['bookingIds'] ?? array_filter([$args['bookingId'] ?? null]);
        $prefix = implode('/', [$snapshot['termId'], $snapshot['view'], $snapshot['revision']]);

        return ['content' => implode("\n", $lines), 'metadata' => ['source' => $classification ? 'gemini' : 'local',
            'revision' => $snapshot['revision'], 'view' => $snapshot['view'], 'selection' => $args['cardId'] ?? null,
            'inputSelection' => $selection, 'languagePreference' => $intent['preference'], 'interpretation' => $resolved,
            'proposal' => $snapshot['proposal'] ?? null,
            'citations' => array_values(array_map(fn ($id) => "$prefix/$id", $ids)),
            'usage' => $classification['usage'] ?? ['inputTokens' => 0, 'outputTokens' => 0, 'contextEstimate' => null, 'remainingQuota' => null]]];
    }
}
