<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;
use App\Scheduling\TransferData;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PlanningAnswer
{
    public function __construct(private SectionPlanner $planner, private ClassCatalog $catalog) {}

    public static function sectionRequest(string $question): ?string
    {
        $prefix = '(?:can you |could you |please )?';
        $action = '(?:suggest|show|find|compare|generate|give me|plan)';
        $subject = '(?:timetable|schedule|placements?)(?: options| alternatives)?';
        if (preg_match("/^$prefix$action (?:a |some |the )?$subject (?:for|in) (?:section )?(.+?)[.!?]*$/iu", trim($question), $match)
            || preg_match("/^$prefix(?:plan|schedule) (?:section )?([a-z][a-z0-9-]*\s+\d[a-z]x?)[.!?]*$/iu", trim($question), $match)) {
            return trim($match[1]);
        }

        return null;
    }

    public static function semesterRequest(string $question): ?array
    {
        [$scope, $targets] = array_pad(preg_split('/\s+allowing moves for\s*/iu', trim($question), 2), 2, null);
        if (! preg_match('/^(?:(?:can you|could you|please) )?(?:plan (?:the |this )?(?:whole |entire )?semester|(?:suggest|show|compare|generate|give me) (?:the |some )?(?:semester (?:(?:timetable|schedule) )?options|(?:timetable|schedule) options for (?:the |this )?semester))[.!?]*$/iu', $scope)) {
            return null;
        }

        return $targets === null ? [] : preg_split('/\s*[,;]\s*/u', rtrim(trim($targets), '.!?'));
    }

    public function authorizedMoves(array $snapshot, array $targets): ?array
    {
        if (count($targets) > 12) {
            return null;
        }
        $rooms = $this->catalog->rooms();
        $bookings = array_values(array_filter($snapshot['entries'], fn (array $entry) => $entry['mode'] === 'schedule'
            && isset($rooms[$entry['roomId']])));
        $ids = [];
        foreach ($targets as $target) {
            if (preg_match('/^booking\s+([a-z0-9:_-]+)$/iu', $target, $match)) {
                $matches = array_filter($bookings, fn (array $entry) => $entry['id'] === $match[1]);
            } elseif (preg_match('/^(.+?)\s+in\s+(.+)$/iu', $target, $match)) {
                $matches = array_filter($bookings, fn (array $entry) => ReadTools::codeKey($entry['label']) === ReadTools::codeKey($match[1])
                    && ClassCatalog::key($entry['section']) === ClassCatalog::key($match[2]));
            } else {
                return null;
            }
            if (count($matches) !== 1) {
                return null;
            }
            $ids[] = reset($matches)['id'];
        }

        return array_values(array_unique($ids));
    }

    public function section(array $snapshot, string $section, array $context): array
    {
        if ($snapshot['view'] !== 'draft') {
            return ['content' => 'Open Editor Mode for the term to see options for its loaded class cards.',
                'metadata' => ['source' => 'local', 'view' => 'published', 'revision' => $snapshot['revision']]];
        }

        $metadata = ['source' => 'local', 'view' => 'draft', 'revision' => $snapshot['revision']];
        try {
            $plan = $this->planner->plan($snapshot['termRecord'], $snapshot['draftState'], $section);
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 422) {
                throw $error;
            }

            return ['content' => 'Choose an exact section from Loaded Faculty Cards in this term.', 'metadata' => $metadata];
        }
        $scope = $plan['section'];
        if ($plan['requestedParts'] === []) {
            return ['content' => "I couldn’t find loaded class parts for $scope in this term. Choose an exact section from Loaded Faculty Cards.",
                'metadata' => $metadata];
        }

        $plan = $this->describe($plan, $snapshot['cards']);
        $plan['version'] = ['termId' => $snapshot['termId'], 'revision' => $snapshot['revision'],
            'generation' => $context['generation'], 'awaitingDecision' => $context['pending'], 'pending' => $snapshot['proposal'] ?? null];

        return ['content' => "Timetable options for $scope. Existing bookings stay fixed. Review the placements and outstanding parts below.",
            'metadata' => $metadata + ['planning' => $plan]];
    }

    public function describe(array $plan, array $cards): array
    {
        $rooms = $this->catalog->rooms();
        $cards = array_column($cards, null, 'id');
        $plan['fixed'] = array_map(static fn (array $slot) => $slot + ['timeLabel' => self::timeLabel($slot)], $plan['fixed']);
        foreach ($plan['options'] as &$option) {
            $option['moveLabels'] = array_map(static function (array $move) use ($rooms): array {
                ['before' => $before, 'after' => $after] = $move;

                return ['id' => $before['id'], 'label' => $before['label'].' · '.$before['section'],
                    'before' => self::timeLabel($before).' · '.($rooms[$before['roomId']] ?? $before['roomLabel']),
                    'after' => self::timeLabel($after).' · '.($rooms[$after['roomId']] ?? $after['roomLabel'])];
            }, $option['moves'] ?? []);
            $option['placements'] = array_map(static function (array $operation) use ($rooms, $cards): string {
                $slot = $operation['input'];
                $card = $cards[$slot['cardId']];
                $slot['end'] = $slot['start'] + $card['parts'][$slot['part']] / 60;

                return implode(' · ', [$card['label'], $card['section'], self::timeLabel($slot), $rooms[$slot['roomId']] ?? $slot['roomId']]);
            }, array_values(array_filter($option['operations'], static fn (array $operation) => $operation['name'] === 'place_part')));
        }
        unset($option);

        return $plan;
    }

    private static function timeLabel(array $slot): string
    {
        $day = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$slot['day']];

        return $day.' · '.TransferData::displayTime($slot['start']).'–'.TransferData::displayTime($slot['end']);
    }
}
