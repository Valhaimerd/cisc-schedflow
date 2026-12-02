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
                abort_unless(! empty($file['findings']['rowCount']), 422, $file['findings']['message'] ?? 'No timetable rows were found.');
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

    public function tables(array $file, array $reference, ?string $dataset): array
    {
        $findings = $file['findings'];
        if ($findings['kind'] === 'csv') {
            $dataset ??= $findings['dataset'];
            abort_unless($dataset && isset(TransferData::COLUMNS[$dataset]), 422, 'Choose the dataset and review the columns.');
        } else {
            $dataset = $findings['dataset'] ?? null;
        }
        $tables = $findings['tables'] ?? [$dataset => $findings['table']];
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
