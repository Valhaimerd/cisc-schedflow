<?php

namespace App\Scheduling\Tuki;

final class FileRequest
{
    public static function purpose(string $caption): string
    {
        $text = mb_strtolower(str_replace('’', "'", trim($caption)));
        $holdPlacement = preg_match("/\b(?:don'?t|do not|never|avoid|huwag|wag)\s+(?:muna\s+)?(?:put|place|schedule|scheduling|placing|ilagay|i-?schedule)\b/u", $text);
        if (preg_match("/\b(?:summary|summariz\w*|summaris\w*|just (?:read|tell|show)|read only|basahin lang|tingnan lang|basa lang|(?:don'?t|do not|huwag|wag)\s+(?:muna(?:ng)?\s+)?(?:build|create|change|touch|gumawa|gawan|baguhin))\b/u", $text)) {
            return 'summary';
        }
        $build = preg_match("/\b(?:build|create|make|set up|gumawa|gawin|buuin|ipagawa)\b.{0,70}\b(?:cards?|classes|missing|kulang)\b|\b(?:kasama|isama)\b.{0,55}\b(?:wala|kulang)\b.{0,25}\bcard\b/u", $text);
        if ($build) {
            $cardsOnly = preg_match("/\b(?:cards? only|only (?:the )?cards?|place (?:them )?later|i'll place|i will place|don't (?:place|schedule)|do not (?:place|schedule)|mamaya|cards? lang)\b/u", $text);
            $place = preg_match('/\b(?:timetable|schedule|place|placements?|put|slot|ipasok|ilagay)\b/u', $text);

            return $holdPlacement || $cardsOnly || ! $place ? 'cards' : 'build-and-place';
        }

        return $holdPlacement ? 'summary' : 'review';
    }

    public static function notice(string $purpose): string
    {
        return match ($purpose) {
            'summary' => 'I’ll read the files locally and summarize their contents.',
            'cards' => 'I’ll prepare the class cards for review and leave their placement to you.',
            'build-and-place' => 'I’ll check the timetable and prepare eligible missing cards and their placements for review.',
            default => 'Your files are saved and queued for local review. Would you like a summary, cards only, or cards and placements?',
        };
    }

    public static function followUp(string $text, array $memory, string $view, string $request): ?array
    {
        $previous = $memory['previous'] ?? [];
        $metadata = $previous['metadata'] ?? [];
        $jobId = $metadata['intakeJob']['id'] ?? $metadata['sourceJobId'] ?? null;
        $files = $metadata['attachments'] ?? $metadata['fileChoices'] ?? [];
        if (! $files || ! $jobId || ($metadata['view'] ?? null) !== $view
            || (! empty($memory['replyTo']) && $memory['replyTo'] !== $previous['requestId'])) {
            return null;
        }
        $choice = trim(preg_replace('/(?:,\s*|\s+)please[.!?]*$/iu', '', mb_strtolower(trim($text))), " \t.!?");
        $shortPurpose = match ($choice) {
            'summary', 'a summary', 'just a summary', 'buod' => 'summary',
            'cards only', 'just the cards', 'only the cards', 'cards lang' => 'cards',
            'cards and placements', 'mga card at iskedyul' => 'build-and-place',
            default => null,
        };
        $purpose = $shortPurpose ?? self::purpose($text);
        $unmatched = $text;
        $named = [];
        foreach ($files as $file) {
            $pattern = '/(?<![\pL\pN_.-])'.preg_quote($file['name'], '/').'(?![\pL\pN_-])/iu';
            if (preg_match($pattern, $text)) {
                $named[] = $file;
                $unmatched = preg_replace($pattern, '', $unmatched);
            }
        }
        $unknownName = preg_match('/[\pL\pN_-]+\.(?:pdf|txt|csv)\b/iu', $unmatched);
        if (! $shortPurpose && ! $named && ! preg_match('/\b(?:this|that|those|these|them|files?|upload|pdf|txt|notes|missing|ito|iyon|mga|kulang)\b/iu', $text)) {
            return null;
        }
        if ($purpose === 'review') {
            if (! $named || empty($metadata['requestedFilePurpose'])) {
                return null;
            }
            $purpose = $metadata['requestedFilePurpose'];
        }
        $base = ['source' => 'local', 'view' => $view, 'sourceJobId' => $jobId,
            'fileChoices' => $files, 'requestedFilePurpose' => $purpose];
        $selected = $named ?: $files;
        if ($unknownName || count($selected) !== 1) {
            return ['content' => 'Which file should I use? '.implode(', ', array_column($files, 'name')).'.', 'metadata' => $base];
        }
        $base['intakeJob'] = ['id' => $jobId, 'status' => 'queued', 'requestId' => $request,
            'attachmentId' => reset($selected)['id'], 'purpose' => $purpose];

        return ['content' => self::notice($purpose), 'metadata' => $base];
    }

    public static function asksForPicker(string $text): bool
    {
        return (bool) preg_match('/\b(?:i (?:have|got)|i[’\']ve got|meron akong|may dala akong)\b.{0,50}\b(?:file|pdf)\b|\b(?:timetable|schedule|list) (?:on my (?:laptop|computer|phone)|to (?:attach|upload))\b|\b(?:attach|upload|mag-upload|i-upload)\b.{0,40}\b(?:file|pdf|txt|timetable|schedule|list)\b/iu', $text);
    }
}
