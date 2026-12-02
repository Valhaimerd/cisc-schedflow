<?php

namespace App\Scheduling\Tuki;

use App\Scheduling\ClassCatalog;
use App\Scheduling\TransferData;

class IntakeTransfer
{
    public function __construct(private IntakeJobs $jobs) {}

    public function source(string $owner, string $term, array $reference): array
    {
        $job = $this->jobs->read($owner, $term, $reference['chatId'], $reference['jobId']);
        abort_unless($job['status'] === 'ready', 409, $job['message'] ?? 'Wait for file processing to finish, then review the rows.');
        foreach ($job['result']['files'] as $file) {
            if ($file['attachment']['id'] === $reference['attachmentId']) {
                if (isset($reference['requestId'])) {
                    $metadata = app(Conversations::class)->assistantMetadata($owner, $term, $reference['chatId'], $reference['requestId']);
                    $intent = $metadata['intakeJob'] ?? [];
                    abort_unless(($intent['id'] ?? '') === $job['id'] && ($intent['attachmentId'] ?? '') === $file['attachment']['id']
                        && ($intent['requestId'] ?? '') === $reference['requestId'] && isset($intent['purpose']), 409, 'This request belongs to another file review.');
                    $file['purpose'] = $intent['purpose'];
                }
                abort_if(($file['purpose'] ?? '') === 'summary', 422, 'This file was sent for a summary. Ask to prepare a review in the chat.');
                abort_unless(! empty($file['findings']['rowCount']) || (($file['purpose'] ?? '') === 'cards' && ! empty($file['findings']['cardDetails'])), 422, $file['findings']['message'] ?? 'No timetable rows were found.');
                abort_unless(isset($file['fingerprint'], $file['findings']['extractorVersion']), 409, 'The intake result is out of date. Send the file again.');

                return $file;
            }
        }

        abort(404, 'This file does not belong to the selected intake result.');
    }

    public function fingerprint(array $file): string
    {
        return hash('sha256', $file['fingerprint'].'|'.$file['findings']['extractorVersion']);
    }

    public function tables(array $file, array $reference, ?string $dataset, object $term, array $state): array
    {
        $findings = $file['findings'];
        if ($findings['kind'] === 'csv') {
            $dataset ??= $findings['dataset'];
            abort_unless($dataset && isset(TransferData::COLUMNS[$dataset]), 422, 'Choose the dataset and review the columns.');
        } else {
            $dataset = $findings['dataset'] ?? null;
        }
        $tables = $findings['tables'] ?? [$dataset => $findings['table']];
        $headers = array_column(array_slice($findings['lines'] ?? [], 0, 8), 'raw');
        foreach ($tables as $table) {
            $headers = [...$headers, ...array_unique(array_column($table['evidence'], 'header'))];
        }
        foreach ($headers as $header) {
            if (preg_match('/\b(first semester|second semester|midyear)[,\s]+AY\s+(\d{4})\s*[-–]\s*(\d{4})\b/iu', $header, $declared)) {
                $semester = ['first semester' => 1, 'second semester' => 2, 'midyear' => 3][strtolower($declared[1])];
                abort_unless((int) $term->semester === $semester && (int) $term->academic_year_start === (int) $declared[2]
                    && (int) $declared[3] === (int) $declared[2] + 1, 422, 'The file names a different semester or academic year. Choose its semester or correct the source.');
            }
        }
        if (in_array($file['purpose'] ?? '', ['build-and-place', 'cards'], true) && in_array($findings['kind'], ['pdf', 'txt'], true)) {
            $tables = app(IntakeClassRows::class)->prepare($tables, $findings['cardDetails'] ?? [], $term, $state, $file['purpose']);
        }
        $source = ['name' => $file['attachment']['name'], 'chatId' => $reference['chatId'], 'attachmentId' => $reference['attachmentId']];
        foreach ($tables as &$table) {
            foreach ($table['evidence'] as &$evidence) {
                $evidence += $source;
            }
            unset($evidence);
        }
        unset($table);

        return $tables;
    }

    public static function resolveCards(array $input, array $existing): array
    {
        foreach ($input as &$item) {
            $dataset = $item['dataset'];
            if (! isset($item['evidence']) || ! str_ends_with($dataset, '_placements') || $item['values']['card_id'] !== '') {
                continue;
            }
            $subject = $item['anchors']['subject_code'] ?? '';
            $section = $item['anchors']['section'] ?? '';
            if ($subject === '' || $section === '') {
                continue;
            }
            $type = $item['anchors']['assessment_type'] ?? '';
            $matches = array_filter($existing[str_replace('_placements', '_cards', $dataset)], static fn ($card) => self::key($card['subject_code']) === self::key($subject) && self::key($card['section']) === self::key($section)
                && ($type === '' || ClassCatalog::key($card['assessment_type'] ?? '') === ClassCatalog::key($type)));
            if (count($matches) === 1) {
                $item['values']['card_id'] = reset($matches)['id'];
            }
        }
        unset($item);

        return $input;
    }

    private static function key(string $value): string
    {
        return str_replace(' ', '', ClassCatalog::key($value));
    }
}
