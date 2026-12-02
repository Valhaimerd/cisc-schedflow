<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\TransferData;

class ReadAnswer
{
    public function __construct(private ReadTools $tools, private GuideProvider $provider, private SmallTalk $smallTalk) {}

    public function compose(string $owner, array $snapshot, string $question, ?string $selection, array $memory, ?callable $onText = null): array
    {
        $interpretation = app(ReleaseAnswer::class)->answer($owner, $snapshot, $question)
            ?? app(OperationAnswer::class)->answer($owner, $snapshot, $question, $selection);
        if ($interpretation !== null) {
            return $interpretation;
        }
        $preference = $memory['languagePreference'] ?? null;
        $previousReply = $memory['previous']['content'] ?? null;
        $localUsage = ['inputTokens' => 0, 'outputTokens' => 0, 'contextEstimate' => null, 'remainingQuota' => null];
        $local = ['source' => 'local', 'view' => $snapshot['view'], 'revision' => $snapshot['revision'], 'usage' => $localUsage];
        if (preg_match('/^(?:(?:can|could) you )?(?:show(?: me)?|open|select|find) (?:the )?(other|another) ([A-Z]{2,10}\s?\d{1,3}[A-Z]?)(?: cards?)?[?.!]*$/iuD', trim($question), $other)) {
            $records = $this->tools->findRecords($snapshot, '', ['code' => $other[2]]);
            $choices = [];
            foreach ($records as $record) {
                if ($record['id'] !== $selection) {
                    $choices[] = ['id' => $record['id'], 'label' => $this->label($record)];
                }
            }

            return ['content' => $choices ? 'Choose the card you want to discuss.' : 'There is no other matching card in this view.',
                'metadata' => $local + ['cardChoices' => $choices]];
        }
        if (FileRequest::asksForPicker($question)) {
            if (! config('tuki.worker_available')) {
                return ['content' => IntakeJobs::WORKER_UNAVAILABLE, 'metadata' => $local];
            }
            return ['content' => 'Choose Attach file, then send the PDF, TXT or CSV with what you want me to do with it.',
                'metadata' => $local + ['attachFile' => true]];
        }
        $previous = $memory['previous'] ?? [];
        $sameView = ($previous['metadata']['view'] ?? null) === $snapshot['view']
            && (empty($memory['replyTo']) || $memory['replyTo'] === $previous['requestId']);
        if (($reply = $this->smallTalk->reply($question, $preference, $sameView ? $previous : [], $snapshot['view'])) !== null) {
            return ['content' => $reply['content'], 'metadata' => $local + ['companion' => $reply['companion']]];
        }
        if (($interpretation = app(LanguageAnswer::class)->answer($owner, $snapshot, $question, $selection, $memory)) !== null) {
            return $interpretation;
        }
        $guides = $this->tools->findGuidance($question);
        [$card, $records, $lines, $choiceTurn] = $this->resolveCard($snapshot, $question, $selection, $memory['choice'], (bool) $guides);
        $citations = [];

        if ($card) {
            $lines = $this->describeCard($card);
            if (! empty($card['source'])) {
                $citations[] = $card['source']['citation'];
            }
            $citations[] = $card['citation'];
            foreach ($card['dependants'] ?? [] as $dependent) {
                $citations[] = $dependent['citation'];
            }
        } elseif ($records) {
            $lines[] = 'Which card do you mean?';
            foreach ($records as $record) {
                $lines[] = $this->label($record);
                $citations[] = $record['citation'];
            }
        }
        if (! $card && ! $records && preg_match('/\b(list|show|find)\s+(?:the\s+)?(subjects|sections|faculty)(?:\s+(?:matching|named)\s+(.+?))?[?.!]*$/iu', $question, $catalogQuery)) {
            $kind = rtrim(strtolower($catalogQuery[2]), 's');
            $items = $this->tools->findRecords($snapshot, trim($catalogQuery[3] ?? ''), ['kind' => $kind]);
            $lines[] = $items ? 'Matching catalog records (up to 12):' : 'No matching catalog records in this view.';
            foreach ($items as $item) {
                $lines[] = implode(' · ', array_filter([$item['code'] ?? null, $item['name'] ?? $item['id']]));
                $citations[] = $item['citation'];
            }
        }
        foreach ($guides as $guide) {
            $lines[] = ($guide['status'] === 'planned' ? 'Planned guidance: ' : '').$guide['excerpt'];
            $citations[] = $guide['citation'];
        }
        if ($lines === []) {
            $lines[] = $this->smallTalk->scopeReply($question, $preference, $previousReply);
        }
        $answer = null;
        if (preg_match('/^(please\s+)?(move|delete|place|publish|remove|change|approve|build|create)\b/i', $question)) {
            array_unshift($lines, 'Tuki can currently inspect records and explain the workflow. Your schedule has not changed.');
        } else {
            $answer = $this->provider->answer($guides, $onText);
        }
        if ($answer) {
            array_unshift($lines, $answer['text']);
        }

        return ['content' => implode("\n\n", $lines), 'metadata' => [
            'source' => $answer ? 'gemini' : 'local', 'view' => $snapshot['view'], 'revision' => $snapshot['revision'],
            'selection' => $card['id'] ?? null, 'choiceTurn' => $choiceTurn,
            'citations' => array_values(array_unique($citations)), 'usage' => $answer['usage'] ?? $localUsage,
        ]];
    }

    private function resolveCard(array $snapshot, string $question, ?string $selection, ?array $choice, bool $hasGuidance): array
    {
        $useChoice = ! $selection && $choice && preg_match('/\b(last|previous|that|this|select(?:ed|ion)?)\b/i', $question);
        $id = $selection ?? ($useChoice ? $choice['metadata']['selection'] : null);
        $card = $id ? $this->tools->inspectCard($snapshot, $id) : null;
        $lines = [];
        $records = [];
        $filters = [];
        $subjectQuestion = $question;
        foreach (array_unique(array_column($snapshot['cards'], 'section')) as $section) {
            if ($section !== '' && preg_match('/(?<!\w)'.preg_quote($section, '/').'(?!\w)/iu', $question)) {
                $filters['section'] = $section;
                $subjectQuestion = str_ireplace($section, '', $question);
                break;
            }
        }
        // Keep an explicitly named section even when this term has no cards for it.
        if (! $filters && preg_match('/\b(?:for|in|section)\s+([A-Z][A-Z0-9-]+\s+[1-6][A-Z]{1,2})\b/iu', $question, $explicit)) {
            $filters['section'] = $explicit[1];
            $subjectQuestion = str_ireplace($explicit[1], '', $question);
        }
        if (! $filters && preg_match('/\b((?:BS[A-Z0-9-]+|AB[A-Z0-9-]+|BAELS|TM|BTVT[A-Z0-9-]+)\s+[1-6][A-Z]{1,2})\b/iu', $question, $sectionMatch)) {
            $filters['section'] = $sectionMatch[1];
            $subjectQuestion = str_ireplace($sectionMatch[1], '', $question);
        }
        if (isset($filters['section']) && $card && strcasecmp($filters['section'], $card['section'] ?? '') !== 0) {
            $card = null;
        }
        if (preg_match('/\b([A-Z]{2,9}\s?\d{1,3}[A-Z]?)\b/i', $subjectQuestion, $match)) {
            $records = $this->tools->findRecords($snapshot, '', $filters + ['code' => $match[1]]);
            if ($card && ReadTools::codeKey($match[1]) !== ReadTools::codeKey($card['label'] ?? '')) {
                $card = null;
            }
            if (! $card && count($records) === 1) {
                $card = $this->tools->inspectCard($snapshot, $records[0]['id']);
            }
            if ($records === [] && ! $card) {
                $description = trim($match[1].' '.($filters['section'] ?? ''));
                $lines[] = "No matching card for $description in this term and view.";
            }
        } elseif ($filters && ! $card) {
            $records = $this->tools->findRecords($snapshot, '', $filters);
        } elseif (! $card && ! $hasGuidance && ! $useChoice) {
            $records = $this->tools->findRecords($snapshot, $question);
            if (count($records) === 1) {
                $card = $this->tools->inspectCard($snapshot, $records[0]['id']);
            }
        }
        if (! $card && ! $records && ! $lines && $useChoice) {
            $lines[] = 'The previously selected card is no longer available in this view.';
        }
        $choiceTurn = $useChoice && ($card['id'] ?? null) === $id ? $choice['ordinal'] : null;

        return [$card, $records, $lines, $choiceTurn];
    }

    private function describeCard(array $card): array
    {
        $lines = [];
        $lines[] = $this->label($card);
        $lines[] = empty($card['placements']) ? 'Unplaced.' : 'Placed on the timetable.';
        if (array_key_exists('faculty', $card)) {
            $lines[] = 'Instructor: '.($card['faculty'] ?: 'Unassigned');
        }
        foreach (array_slice($card['placements'], 0, 12) as $placement) {
            $when = $placement['date'] ?? (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$placement['day'] ?? -1] ?? '');
            $time = isset($placement['start'], $placement['end']) ? TransferData::displayTime($placement['start']).'–'.TransferData::displayTime($placement['end']) : '';
            $lines[] = implode(' · ', array_filter([$when, $time, $placement['roomLabel'] ?? $card['venue'] ?? null]));
        }
        array_push($lines, ...($card['blockers'] ?? []));
        if (! empty($card['source'])) {
            $lines[] = 'Source class: '.$this->label($card['source']);
        }

        return $lines;
    }

    private function label(array $card): string
    {
        return implode(' · ', array_filter([$card['label'] ?? null, $card['subject'] ?? null, $card['section'] ?? null]));
    }
}
