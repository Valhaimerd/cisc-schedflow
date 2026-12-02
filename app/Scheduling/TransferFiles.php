<?php

namespace App\Scheduling;

use DateInterval;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use XMLReader;
use ZipArchive;

final class TransferFiles
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_ROWS = 5000;

    private const MAX_COLUMNS = 96;

    private const MAX_CELLS = 100_000;

    private const MAX_SHEETS = 24;

    /** Each sheet has columns and associative rows. sources and issues use the same row offsets. */
    public function readTables(UploadedFile $file, string $csvDataset = ''): array
    {
        $path = $file->getRealPath();
        if (! $file->isValid() || ! $path || ! filesize($path) || filesize($path) > self::MAX_BYTES) {
            $this->invalid('Choose a nonempty file of up to 10 MiB.');
        }

        try {
            return match (strtolower($file->getClientOriginalExtension())) {
                'xlsx' => $this->workbook($path),
                'csv' => $this->csv($path, $csvDataset),
                'ics' => (new TransferCalendar)->read($path),
                default => $this->invalid('Choose a tabular Excel workbook (.xlsx), UTF-8 CSV, or iCalendar file (.ics).'),
            };
        } catch (ValidationException $error) {
            throw $error;
        } catch (\Exception|\ValueError $error) {
            $this->invalid('The file could not be read. Check its format and export a new copy.');
        }
    }

    public function downloadTables(array $tables, string $format, string $filename): Response
    {
        if (! $tables || ! in_array($format, ['csv', 'xlsx'], true) || ($format === 'csv' && count($tables) !== 1)) {
            $this->invalid('Choose one table for CSV, or one or more sheets for Excel.');
        }
        $name = $this->filename($filename, $format);
        if ($format === 'csv') {
            $table = reset($tables);

            return response()->streamDownload(function () use ($table) {
                $stream = fopen('php://output', 'wb');
                fwrite($stream, "\xEF\xBB\xBF");
                foreach ($this->cellsForTable($table) as $cells) {
                    fputcsv($stream, array_map($this->csvLiteral(...), $cells), ',', '"', '', "\r\n");
                }
                fclose($stream);
            }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        }

        $path = tempnam(sys_get_temp_dir(), 'sf-export-');
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            try {
                foreach ($tables as $dataset => $table) {
                    $sheet = $dataset === array_key_first($tables) ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                    $sheet->setName((string) $dataset);
                    foreach ($this->cellsForTable($table) as $cells) {
                        // The string cell constructor keeps a leading "=" literal and preserves codes with leading zeros.
                        $writer->addRow(new Row(array_map(fn ($value) => new StringCell($value), $cells)));
                    }
                }
            } finally {
                $writer->close();
            }

            return response()->download($path, $name, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ])->setPrivate()->deleteFileAfterSend();
        } catch (Throwable $error) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $error;
        }
    }

    public function downloadCalendar(array $entries, string $startsOn, string $endsOn, array $nonTeachingDates, string $filename, array $suspensions = [], string $termId = '', ?string $reviewLabel = null, ?string $reviewVersion = null): Response
    {
        $text = (new TransferCalendar)->write($entries, $startsOn, $endsOn, $nonTeachingDates, $suspensions, $termId, $reviewLabel, $reviewVersion);

        return response()->streamDownload(static function () use ($text) {
            echo $text;
        }, $this->filename($filename, 'ics'), ['Content-Type' => 'text/calendar; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function cellsForTable(array $table): iterable
    {
        yield $table['columns'];
        foreach ($table['rows'] as $row) {
            yield array_map(static function ($key) use ($row) {
                $value = $row[$key] ?? '';

                return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            }, $table['columns']);
        }
    }

    private function filename(string $name, string $format): string
    {
        $base = preg_replace('/\.(csv|xlsx|ics)$/i', '', $name);
        $slug = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $base), '.-');

        return ($slug ?: 'schedflow').'.'.$format;
    }

    private function csvLiteral(string $value): string
    {
        return preg_match("/^(?:'|[\t\r\n]|[\\p{Z}\\s]*[=+@-])/u", $value) ? "'".$value : $value;
    }

    /** Preserve surplus cells for the registrar to map in a chat intake review. */
    public function intakeCsv(string $path): array
    {
        return $this->csv($path, 'intake', true)['intake'];
    }

    private function csv(string $path, string $dataset, bool $intake = false): array
    {
        if ($dataset === '') {
            $this->invalid('Choose the dataset for this CSV.');
        }
        $stream = fopen($path, 'rb');
        if (fread($stream, 3) !== "\xEF\xBB\xBF") {
            rewind($stream);
        }
        $table = $this->emptyTable();
        $rowNumber = $count = $cells = 0;
        try {
            while (! feof($stream)) {
                $startByte = ftell($stream);
                $line = fgetcsv($stream, 65_537, ',', '"', '');
                if ($line === false) {
                    break;
                }
                if (ftell($stream) - $startByte > 65_536) {
                    $this->invalid('Keep each CSV record within 64 KiB.');
                }
                $rowNumber++;
                if (count($line) > self::MAX_COLUMNS) {
                    $this->invalid('A CSV can contain up to 96 columns.');
                }
                $values = [];
                foreach ($line as $cell) {
                    $cell = (string) $cell;
                    if (! mb_check_encoding($cell, 'UTF-8') || str_contains($cell, "\0")) {
                        $this->invalid('Save the CSV as UTF-8 text and upload it again.');
                    }
                    $rest = substr($cell, 1);
                    $values[] = str_starts_with($cell, "'") && $this->csvLiteral($rest) !== $rest ? $rest : $cell;
                }
                $cells += count($values);
                if ($cells > self::MAX_CELLS || $rowNumber > self::MAX_ROWS + 1) {
                    $this->invalid('Choose a smaller file with up to 5,000 records and 100,000 cells.');
                }
                if ($intake && $table['columns']) {
                    for ($i = count($table['columns']); $i < count($values); $i++) {
                        $column = 'Column '.self::columnLetter($i);
                        while (in_array($column, $table['columns'], true)) {
                            $column .= '*';
                        }
                        $table['columns'][] = $column;
                    }
                }
                $this->append($table, $values, $rowNumber, null, $count);
            }
        } finally {
            fclose($stream);
        }
        if (! $table['columns']) {
            $this->invalid('The CSV needs a header row.');
        }

        return [$dataset => $table];
    }

    public static function columnLetter(int $offset): string
    {
        return ($offset >= 26 ? chr(64 + intdiv($offset, 26)) : '').chr(65 + $offset % 26);
    }

    private function workbook(string $path): array
    {
        $formulaRows = $this->inspectArchive($path);
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
        $reader->open($path);
        $tables = [];
        $count = 0;
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if (count($tables) >= self::MAX_SHEETS) {
                    $this->invalid('Choose a workbook with up to 24 worksheets.');
                }
                $table = $this->emptyTable();
                foreach ($sheet->getRowIterator() as $rowNumber => $row) {
                    if ($rowNumber > self::MAX_ROWS + 1) {
                        $this->invalid('Each worksheet can contain up to 5,000 records.');
                    }
                    $values = [];
                    $hasFormula = isset($formulaRows[$sheet->getName()][$rowNumber]);
                    $issue = $hasFormula ? 'Replace formulas with literal values before importing this row.' : null;
                    foreach ($row->cells as $index => $cell) {
                        $value = $cell->getValue();
                        // OpenSpout also returns FormulaCell for literal Excel text beginning with "=".
                        if (($cell instanceof FormulaCell && $hasFormula)
                            || $cell instanceof ErrorCell || $value instanceof DateInterval) {
                            $issue = 'Replace formulas, errors, and durations with literal field values.';
                            $value = '';
                        } elseif ($value instanceof DateTimeInterface) {
                            $column = strtolower($table['columns'][$index] ?? '');
                            $value = str_contains($column, 'time') ? $value->format('H:i') : $value->format('Y-m-d');
                        } elseif (is_array($value)) {
                            $value = implode('', array_column($value, 'text'));
                        }
                        $values[$index] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
                    }
                    $this->append($table, $values, $rowNumber, $issue, $count);
                }
                if ($table['columns']) {
                    $tables[$sheet->getName()] = $table;
                }
            }
        } finally {
            $reader->close();
        }
        if (! $tables) {
            $this->invalid('This workbook has no tabular sheets. Use a SchedFlow template for a painted timetable.');
        }

        return $tables;
    }

    private function emptyTable(): array
    {
        return ['columns' => [], 'rows' => [], 'sources' => [], 'issues' => []];
    }

    private function append(array &$table, array $cells, int $number, ?string $issue, int &$count): void
    {
        if (! $issue && ! array_filter($cells, fn ($value) => $value !== '')) {
            return;
        }
        if (! $table['columns']) {
            if (isset($cells[0])) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cells[0]);
            }
            while ($cells && end($cells) === '') {
                array_pop($cells);
            }
            $columns = array_map('trim', $cells);
            $keys = array_map('mb_strtolower', $columns);
            if ($issue || ! $columns || in_array('', $columns, true) || count(array_unique($keys)) !== count($keys)) {
                $this->invalid("Row $number needs a distinct text heading for every column. Use a tabular template for painted schedules.");
            }
            $table['columns'] = $columns;

            return;
        }
        if (++$count > self::MAX_ROWS) {
            $this->invalid('Choose up to 5,000 records per file.');
        }
        $columns = $table['columns'];
        if (array_filter(array_slice($cells, count($columns)), fn ($value) => $value !== '')) {
            $issue ??= 'A value has no column heading. Correct the source or skip this row.';
        }
        $row = [];
        foreach ($columns as $i => $column) {
            $row[$column] = $cells[$i] ?? '';
        }
        $table['rows'][] = $row;
        $table['sources'][] = $number;
        $table['issues'][] = $issue;
    }

    private function inspectArchive(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->invalid('Choose an unencrypted .xlsx workbook.');
        }
        try {
            if ($zip->locateName('xl/workbook.xml') === false || $zip->locateName('[Content_Types].xml') === false || $zip->numFiles > 512) {
                $this->invalid('Choose a valid .xlsx workbook with up to 512 package parts.');
            }
            $total = $cells = 0;
            $formulaParts = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $name = $stat['name'];
                $total += $stat['size'];
                if ($total > 32 * 1024 * 1024 || $stat['size'] > 12 * 1024 * 1024 || ! empty($stat['encryption_method'])
                    || preg_match('~(^/|\\\\|(^|/)\.\.(/|$)|:|vbaProject\.bin$)~i', $name)) {
                    $this->invalid('Choose a smaller, unencrypted workbook without macros.');
                }
                if (str_starts_with($name, 'xl/worksheets/') && str_ends_with($name, '.xml')) {
                    $formulaParts[$name] = $this->inspectSheet($zip->getFromIndex($index), $cells);
                }
            }
            // Use relationship targets, since a renamed or reordered sheet keeps its internal part name.
            $relationships = simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'), options: LIBXML_NONET);
            $workbook = simplexml_load_string($zip->getFromName('xl/workbook.xml'), options: LIBXML_NONET);
            if (! $relationships || ! $workbook) {
                $this->invalid('Check the Excel workbook structure and save a new copy.');
            }
            $byRelationship = [];
            foreach ($relationships->xpath('//*[local-name()="Relationship"]') as $relation) {
                if (str_ends_with((string) $relation['Type'], '/worksheet')) {
                    $target = (string) $relation['Target'];
                    $part = str_starts_with($target, '/') ? substr($target, 1) : 'xl/'.$target;
                    if (! array_key_exists($part, $formulaParts) || (string) $relation['TargetMode'] === 'External') {
                        $this->invalid('Use workbook sheets stored inside the Excel file.');
                    }
                    $byRelationship[(string) $relation['Id']] = $formulaParts[$part];
                }
            }
            $bySheet = [];
            foreach ($workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"]') as $sheet) {
                $id = (string) ($sheet->xpath('@*[local-name()="id"]')[0] ?? '');
                $bySheet[(string) $sheet['name']] = $byRelationship[$id] ?? [];
            }

            return $bySheet;
        } finally {
            $zip->close();
        }
    }

    private function inspectSheet(string $xml, int &$cells): array
    {
        $reader = XMLReader::XML($xml, null, LIBXML_NONET);
        $formulaRows = [];
        $rowNumber = 0;
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE) {
                $this->invalid('Choose a workbook without custom XML declarations.');
            }
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->localName === 'row') {
                $rowNumber = (int) ($reader->getAttribute('r') ?? ($rowNumber + 1));
                $span = $reader->getAttribute('spans');
                if (($span && (int) substr(strrchr($span, ':') ?: '', 1) > self::MAX_COLUMNS)
                    || (int) $reader->getAttribute('r') > self::MAX_ROWS + 1) {
                    $this->invalid('The worksheet exceeds the row or column limit. Export only the data area.');
                }
            }
            if ($reader->localName === 'f') {
                $formulaRows[$rowNumber] = true;
            }
            if ($reader->localName === 'c' && ++$cells > self::MAX_CELLS) {
                $this->invalid('Choose a workbook with up to 100,000 cells.');
            }
            if (in_array($reader->localName, ['dimension', 'c'], true)) {
                $ref = $reader->getAttribute($reader->localName === 'c' ? 'r' : 'ref');
                foreach (explode(':', (string) $ref) as $coordinate) {
                    if ($coordinate !== '' && ! preg_match('/^([A-Z]|[AB][A-Z]|C[A-R])[1-9][0-9]{0,3}$/D', $coordinate)) {
                        $this->invalid('The worksheet exceeds the supported data area. Use up to 96 columns in a tabular template.');
                    }
                }
            }
        }
        $reader->close();

        return $formulaRows;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
