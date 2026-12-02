<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class OperationAnswer
{
    public function __construct(private ProposalOperations $operations, private PendingReviewState $pending) {}

    public function answer(string $owner, array $snapshot, string $question, ?string $selection): ?array
    {
        $preview = false;
        if (preg_match('/^(?:please )?(?:take|pull) (?:this|that) (?:one|class|lecture|card) off (?:mon|tues|wednes|thurs|fri|satur|sun)day[.!?]*$/iuD', trim($question))) {
            return $this->reply('Would you like to leave the class unplaced or move it to another day?', 'clarify');
        }
        if (preg_match('/^\s*(Preview plan|Plan):\s*(.+)$/isu', $question, $match)) {
            $preview = strcasecmp($match[1], 'Preview plan') === 0;
            try {
                $command = json_decode($match[2], true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return $this->reply('The scheduling plan needs valid JSON.', 'clarify');
            }
            if (! is_array($command) || array_keys($command) !== ['operations']) {
                return $this->reply('Supply a list of named operations with their inputs.', 'clarify');
            }
        } elseif (preg_match('/^\s*(?:please\s+)?build\s+(?:a\s+)?class\s+(.+?)\s+for\s+(.+?)\s+with\s+(.+?)(?:\s+and labs by\s+(.+?))?[.!]?\s*$/iu', $question, $match)) {
            $operation = $this->classBuild($snapshot, $match);
            if (is_string($operation)) {
                return $this->reply($operation, 'clarify');
            }
            $command = ['operations' => [$operation]];
        } elseif (preg_match('/^\s*(?:please\s+)?unplace\s+this\s+(class|quiz|assessment|exam|booking)[.!]?\s*$/iu', $question, $match)) {
            $card = $this->selected($snapshot, $selection, $match[1]);
            $bookings = $card ? array_values(array_filter($snapshot['entries'], fn ($entry) => ($entry['cardId'] ?? null) === $card['id'])) : [];
            if (count($bookings) !== 1) {
                return $this->reply('Choose one booking. For a card with multiple parts, give the exact booking ID in a plan.', 'clarify');
            }
            $command = ['operations' => [['name' => 'unplace', 'input' => ['bookingId' => $bookings[0]['id']]]]];
        } elseif (preg_match('/^\s*(?:please\s+)?(?:remove|delete)\s+this\s+(?:class|class card|lecture|lecture group)[.!]?\s*$/iu', $question)) {
            if (! $selection) {
                return $this->reply('Select the class or lecture group you want to remove.', 'clarify');
            }
            $command = ['operations' => [['name' => 'remove_class', 'input' => ['id' => $selection]]]];
        } elseif (preg_match('/^\s*(?:please\s+)?(?:remove|delete)\s+this\s+(assessment|quiz|exam)[.!]?\s*$/iu', $question, $match)) {
            if (! $this->selected($snapshot, $selection, $match[1])) {
                return $this->reply('Select the assessment you want to remove.', 'clarify');
            }
            $command = ['operations' => [['name' => 'remove_assessment', 'input' => ['id' => $selection]]]];
        } elseif (preg_match('/^\s*(?:please\s+)?build\s+(?:a\s+)?(?:(60|90|120|150|180)[ -]minute\s+)?(quiz|exam|practical|removal exam)\s+from\s+this\s+class[.!]?\s*$/iu', $question, $match)) {
            if (! $selection) {
                return $this->reply('Select the placed class for this assessment.', 'clarify');
            }
            $command = ['operations' => [['name' => 'build_assessment', 'input' => [
                'id' => 'assessment-'.Str::uuid(), 'sourceCardId' => $selection,
                'assessmentType' => ucfirst(strtolower($match[2])), 'minutes' => (int) ($match[1] ?: 60),
            ]]]];
        } elseif (preg_match('/^\s*(?:please\s+)?(?:change|edit)\s+this\s+(assessment|quiz|exam)\s+to\s+(60|90|120|150|180)\s+minutes[.!]?\s*$/iu', $question, $match)) {
            if (! $this->selected($snapshot, $selection, $match[1])) {
                return $this->reply('Select the assessment you want to edit.', 'clarify');
            }
            $command = ['operations' => [['name' => 'edit_assessment', 'input' => ['id' => $selection, 'minutes' => (int) $match[2]]]]];
        } elseif ($operation = app(InstructorChange::class)->resolve($snapshot, $question, $selection, $preview)
            ?? $this->cardFields($question, $snapshot, $selection) ?? $this->sectionOperation($question) ?? $this->subjectOperation($snapshot, $question)) {
            if (is_string($operation)) {
                return $this->reply($operation, 'clarify');
            }
            $command = ['operations' => [$operation]];
        } else {
            return null;
        }

        if (! $preview && $this->pending->exists($owner)) {
            return $this->reply('Choose Approve or Decline for the pending proposal first.', 'review-pending');
        }
        if ($snapshot['view'] !== 'draft' || ! isset($snapshot['draftState']['setup'])) {
            return $this->reply('Open the private draft for this semester to check the change.', 'blocked');
        }
        try {
            $result = $this->operations->simulate($snapshot['termRecord'], $snapshot['draftState'], $command);
        } catch (ValidationException $error) {
            return $this->reply($error->validator->errors()->first(), 'blocked');
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 422) {
                throw $error;
            }

            return $this->reply($error->getMessage(), 'blocked');
        }
        if ($result['status'] === 'unchanged') {
            return $this->reply('The requested plan matches the current draft.', 'unchanged');
        }

        $count = count($result['operations']);
        $description = $count === 1 ? 'One scheduling change passed validation.' : "$count scheduling changes passed validation.";
        $operation = $command['operations'][0];
        if ($count === 1 && $operation['name'] === 'edit_class' && isset($operation['input']['facultyId'])) {
            $cardId = $operation['input']['id'];
            $before = collect($snapshot['cards'])->firstWhere('id', $cardId);
            $after = collect($result['state']['cards'])->firstWhere('id', $cardId);
            $description = $after['label'].' · '.$after['section'].' — '.($before['instructor'] ?: 'Unassigned').' → '.$after['instructor'].'.';
            if ($preview) {
                $description .= ' This reassignment passes the current schedule checks.';
            }
        }
        $interpretation = ['explicitStage' => ! $preview, 'operationCommand' => $result['command']];

        return $this->reply($description, 'simulated', $interpretation);
    }

    private function cardFields(string $question, array $snapshot, ?string $selection): array|string|null
    {
        $text = trim(preg_replace('/^(?:(?:could|can|would) you (?:please )?|please )/iu', '', trim($question)), " \t\r\n.!?");
        $split = preg_match('/^(?:split|divide|break up|hatiin)(?: (?:this|the|ang|itong|selected|lecture|class|card|klase)){1,4} (?:into|sa) (two|three|2|3) (\d+)[ -](?:minute|min)(?: meetings?| parts?| sessions?)?$/iuD', $text, $parts);
        $venue = preg_match('/^(?:make|use) (.+?) (?:the |as the )?(?:venue|default room) for this (?:card|lecture|class)$/iuD', $text, $room);
        if (! $split && ! $venue) {
            return null;
        }
        $card = $this->selected($snapshot, $selection, 'class');
        if (! $card || (! empty($card['lab']) && preg_match('/\blecture\b/iu', $text))) {
            return 'Select the class card you want to edit.';
        }
        if ($split) {
            $minutes = array_fill(0, in_array(strtolower($parts[1]), ['two', '2'], true) ? 2 : 3, (int) $parts[2]);
            if (array_sum($minutes) !== array_sum($card['parts'])) {
                return 'The meeting lengths must add up to the current class duration.';
            }
            $fields = ['parts' => $minutes];
        } else {
            $rooms = array_filter(app(ClassCatalog::class)->rooms(), fn ($name) => ClassCatalog::key($name) === ClassCatalog::key($room[1]));
            if (count($rooms) !== 1) {
                return 'Give the name of a mapped room for this card.';
            }
            $fields = ['venue' => reset($rooms)];
        }

        return ['name' => 'edit_class', 'input' => ['id' => $selection] + $fields];
    }

    private function selected(array $snapshot, ?string $selection, string $kind): ?array
    {
        $card = $selection ? array_column($snapshot['cards'], null, 'id')[$selection] ?? null : null;
        if (! $card) {
            return null;
        }
        $matching = match (strtolower($kind)) {
            'class' => $card['mode'] === 'schedule',
            'quiz', 'exam' => strcasecmp($card['assessmentType'] ?? '', $kind) === 0,
            'assessment' => $card['mode'] === 'exam',
            'booking' => true,
            default => false,
        };

        return $matching ? $card : null;
    }

    private function sectionOperation(string $question): ?array
    {
        $text = trim($question);
        if (preg_match('/^Add program ([A-Z][A-Z0-9-]{1,31}) named ([^?!]+?)\.?$/iu', $text, $match)) {
            return ['name' => 'program_add', 'input' => ['code' => strtoupper($match[1]), 'name' => $match[2]]];
        }
        if (preg_match('/^Remove program ([A-Z][A-Z0-9-]{1,31})[.!]?$/i', $text, $match)) {
            return ['name' => 'program_remove', 'input' => ['code' => strtoupper($match[1])]];
        }
        if (preg_match('/^(Enable|Disable) years? ([1-4](?:(?:, ?| and )[1-4])*) for ([A-Z][A-Z0-9-]{1,31})[.!]?$/i', $text, $match)) {
            preg_match_all('/[1-4]/', $match[2], $years);

            return ['name' => 'program_years', 'input' => ['code' => strtoupper($match[3]), 'years' => array_map(intval(...), $years[0]),
                'enabled' => strcasecmp($match[1], 'enable') === 0]];
        }
        if (preg_match('/^(Add|Remove) (?:a )?year ([1-4]) section (?:to|from) ([A-Z][A-Z0-9-]{1,31})[.!]?$/i', $text, $match)) {
            return ['name' => 'section_count', 'input' => ['code' => strtoupper($match[3]), 'year' => (int) $match[2],
                'delta' => strcasecmp($match[1], 'add') === 0 ? 1 : -1]];
        }

        return null;
    }

    private function subjectOperation(array $snapshot, string $question): array|string|null
    {
        $text = trim($question);
        if (preg_match('/^Add custom subject (.+?) named "([^"]+)" with (\d+(?:\.\d+)?) units?( and lab)?[.!]?$/iu', $text, $fields)) {
            return ['name' => 'subject_create', 'input' => ['id' => 'custom-subject:'.Str::uuid(),
                'code' => $fields[1], 'name' => $fields[2], 'units' => (float) $fields[3],
                'labMinutes' => isset($fields[4]) ? 180 : null]];
        }
        $rename = preg_match('/^Rename custom subject (.+?) to "([^"]+)"[.!]?$/iu', $text, $fields);
        if (! $rename && ! preg_match('/^Delete custom subject ([^?!]+?)[.!]?$/iu', $text, $fields)) {
            return null;
        }
        if ($snapshot['view'] !== 'draft' || ! isset($snapshot['draftState']['setup'])) {
            return 'Open the private draft to choose a custom subject.';
        }
        $catalog = app(ClassCatalog::class)->forTerm($snapshot['termRecord'], $snapshot['draftState']['setup'], $snapshot['draftState']['subjectEffects'] ?? []);
        $subject = $this->one(array_filter($catalog['subjects'], fn ($item) => ! empty($item['custom'])), $fields[1]);
        if (! $subject) {
            return 'Give the exact code of an existing custom subject.';
        }

        return $rename
            ? ['name' => 'subject_edit', 'input' => ['id' => $subject['id'], 'fields' => ['name' => $fields[2]]]]
            : ['name' => 'subject_delete', 'input' => ['id' => $subject['id']]];
    }

    private function classBuild(array $snapshot, array $match): array|string
    {
        if ($snapshot['view'] !== 'draft' || ! isset($snapshot['draftState']['setup'])) {
            return 'Open the private draft to choose a subject, section and faculty.';
        }
        $state = $snapshot['draftState'];
        $catalog = app(ClassCatalog::class)->forTerm($snapshot['termRecord'], $state['setup'], $state['subjectEffects'] ?? []);
        $subject = $this->one($catalog['subjects'], $match[1]);
        $section = $this->one($catalog['sections'], $match[2]);
        $faculty = $this->one($catalog['faculty'], $match[3]);
        if (! $subject || ! $section || ! $faculty) {
            return 'Use a unique subject code, section and active faculty name. Ask me to list matching records if needed.';
        }
        $labs = [];
        foreach (isset($match[4]) ? explode(',', $match[4]) : [] as $label) {
            $instructor = $this->one($catalog['faculty'], trim($label));
            if (! $instructor || empty($subject['labComponentId'])) {
                return 'Choose an active faculty member for each required lab group.';
            }
            $labs[] = ['id' => 'lab-'.Str::uuid(), 'subjectId' => $subject['labComponentId'], 'facultyId' => $instructor['id']];
        }

        return ['name' => 'build_class', 'input' => ['id' => 'class-'.Str::uuid(), 'subjectId' => $subject['id'],
            'sectionId' => $section['id'], 'facultyId' => $faculty['id'], 'labs' => $labs]];
    }

    private function one(array $records, string $label): ?array
    {
        $key = ClassCatalog::key($label);
        $matches = array_values(array_filter($records, fn ($record) => $key === ClassCatalog::key($record['name']) || $key === ClassCatalog::key($record['id'])
            || (isset($record['code']) && ReadTools::codeKey($record['code']) === ReadTools::codeKey($label))));

        return count($matches) === 1 ? $matches[0] : null;
    }

    private function reply(string $content, string $reason, array $interpretation = []): array
    {
        return ['content' => $content, 'metadata' => ['source' => 'local',
            'interpretation' => $interpretation + ['reason' => $reason]]];
    }
}
