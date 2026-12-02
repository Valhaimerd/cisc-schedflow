<?php

namespace App\Scheduling\Tuki;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class PdfIntake
{
    public const VERSION = 'poppler-grid-1';

    private const MAX_PAGES = 12;

    private const RASTER_SIZE = 1024;

    public function read(string $path): array
    {
        $deadline = microtime(true) + 18;
        $info = $this->run(['pdfinfo', '-f', '1', '-l', (string) self::MAX_PAGES, '-box', $path], $deadline);
        if (! preg_match('/^Pages:\s+(\d+)/m', $info, $count) || preg_match('/^Encrypted:\s+yes/im', $info)) {
            return $this->result('Use a readable PDF without a password.');
        }
        $pageCount = (int) $count[1];
        if ($pageCount > self::MAX_PAGES) {
            return $this->result('Split this PDF into files of at most '.self::MAX_PAGES.' pages.', $pageCount);
        }
        preg_match_all('/^Page\s+(\d+)\s+rot:\s+(\d+)/m', $info, $turns, PREG_SET_ORDER);
        $rotations = array_column($turns, 2, 1);
        $images = $this->run(['pdfimages', '-list', $path], $deadline, requireClean: true);
        if ($images === '') {
            return $this->result('The embedded images could not be inspected. Use a clean PDF or the original sheet.', $pageCount);
        }
        preg_match_all('/^\s*(\d+)\s+\d+\s+\S+\s+(\d+)\s+(\d+)\s+/m', $images, $sizes, PREG_SET_ORDER);
        $pixels = 0;
        foreach ($sizes as [,,$width, $height]) {
            $pixels += (int) $width * (int) $height;
            if ($pixels > 12_000_000) {
                return $this->result('This PDF contains embedded image data above the pixel limit. Use a lower-resolution source or the original sheet.', $pageCount);
            }
        }
        if (count($sizes) > 80) {
            return $this->result('This PDF contains too many embedded images. Split it into smaller files or use the original sheet.', $pageCount);
        }

        $temp = tempnam(sys_get_temp_dir(), 'tuki-pdf-');
        if ($temp === false) {
            throw new RuntimeException('PDF processing could not start.');
        }
        try {
            $this->run(['pdftotext', '-cropbox', '-enc', 'UTF-8', '-tsv', $path, $temp], $deadline);
            if (filesize($temp) > 1_000_000) {
                return $this->result('Split this PDF into smaller sections for table review.', $pageCount);
            }
            $pages = $this->words(file($temp, FILE_IGNORE_NEW_LINES), $rotations);
            $tables = $pagesWithIssues = [];
            $hasWords = false;
            foreach ($pages as $number => $page) {
                $hasWords = $hasWords || $page['words'] !== [];
                $grid = PdfTimetableGrid::detect($page['words'], $page['width'], $page['height']);
                if ($grid === null) {
                    $pagesWithIssues[] = ['page' => $number, 'message' => $page['words'] === []
                        ? 'This page has no readable text layer. Use the original sheet or a searchable PDF.'
                        : 'No readable day and time grid found on this page.'];

                    continue;
                }
                $this->run(['pdftoppm', '-f', (string) $number, '-l', (string) $number, '-singlefile', '-cropbox', '-gray',
                    '-scale-to', (string) self::RASTER_SIZE, $path, $temp], $deadline);
                $pgm = is_file("$temp.pgm") ? file_get_contents("$temp.pgm", length: self::RASTER_SIZE ** 2 + 128) : false;
                @unlink("$temp.pgm");
                $tableRows = $pgm === false ? [] : $grid->rows($number, $pgm);
                $this->remaining($deadline);
                if ($tableRows === []) {
                    $pagesWithIssues[] = ['page' => $number, 'message' => 'Timetable cell boundaries are unclear. Use the original sheet or confirm the details manually.'];
                }
                foreach ($tableRows as $record) {
                    ['dataset' => $dataset, 'row' => $row, 'evidence' => $evidence, 'issue' => $issue] = $record;
                    $tables[$dataset] ??= ['columns' => array_keys($row), 'rows' => [], 'sources' => [], 'evidence' => [], 'issues' => []];
                    $tables[$dataset]['rows'][] = $row;
                    $tables[$dataset]['sources'][] = "page-$number-cell-".$evidence['cell'];
                    $tables[$dataset]['evidence'][] = $evidence;
                    $tables[$dataset]['issues'][] = $issue;
                }
            }
        } finally {
            @unlink("$temp.pgm");
            @unlink($temp);
        }

        $rowCount = array_sum(array_map(fn (array $table) => count($table['rows']), $tables));
        if ($rowCount > 500 || strlen(json_encode($tables, JSON_THROW_ON_ERROR)) > 1_000_000) {
            return $this->result('Split this PDF into sections with at most 500 timetable cells.', $pageCount);
        }
        $needsReview = false;
        foreach ($tables as $table) {
            $needsReview = $needsReview || array_filter($table['issues']) !== []
                || in_array('', array_column($table['rows'], 'room_id'), true)
                || in_array('', array_column($table['rows'], 'date'), true);
        }
        $message = match (true) {
            $rowCount > 0 && $needsReview => 'Some timetable cells need their venue, date or interval checked against the PDF.',
            $rowCount > 0 => null,
            $hasWords => 'No timetable rows found in this PDF.',
            default => 'No readable text found. Use the original sheet or a searchable PDF.',
        };

        return array_replace($this->result($message, $pageCount), compact('rowCount'), ['pageIssues' => $pagesWithIssues])
            + (count($tables) === 1 ? ['dataset' => array_key_first($tables), 'table' => reset($tables)] : ['tables' => $tables]);
    }

    private function result(?string $message, int $pageCount = 0): array
    {
        return ['kind' => 'pdf', 'rowCount' => 0, 'pageCount' => $pageCount, 'message' => $message, 'extractorVersion' => self::VERSION];
    }

    private function remaining(float $deadline): int
    {
        $seconds = (int) floor($deadline - microtime(true));
        if ($seconds < 1) {
            throw new RuntimeException('The PDF extraction reached its time limit.');
        }

        return min($seconds, 6);
    }

    private function run(array $command, float $deadline, bool $requireClean = false): string
    {
        $process = Process::env(['LC_ALL' => 'C'])->timeout($this->remaining($deadline))->run($command);

        return $process->successful() && (! $requireClean || trim($process->errorOutput()) === '') ? $process->output() : '';
    }

    private function words(array $lines, array $rotations): array
    {
        $pages = [];
        foreach ($lines as $line) {
            $cells = explode("\t", $line, 12);
            if (count($cells) !== 12) {
                continue;
            }
            [$level, $page] = $cells;
            if ($level === '1') {
                [$width, $height] = [(float) $cells[8], (float) $cells[9]];
                if ((int) ($rotations[$page] ?? 0) % 180 === 90) {
                    [$width, $height] = [$height, $width];
                }
                if ($width > 0 && $height > 0 && max($width, $height) < 4000) {
                    $pages[$page] = compact('width', 'height') + ['words' => []];
                }
            } elseif ($level === '5' && isset($pages[$page]) && count($pages[$page]['words']) < 4500) {
                [$left, $top, $width, $height] = array_map('floatval', array_slice($cells, 6, 4));
                $text = trim($cells[11]);
                if ($text !== '' && mb_check_encoding($text, 'UTF-8') && $width > 0 && $height > 0
                    && $left >= 0 && $top >= 0 && $left + $width < $pages[$page]['width'] + 1 && $top + $height < $pages[$page]['height'] + 1) {
                    $pages[$page]['words'][] = ['text' => mb_strimwidth($text, 0, 250), 'bounds' => [$left, $top, $left + $width, $top + $height]];
                }
            }
        }

        return $pages;
    }
}
