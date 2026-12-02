<?php

namespace Tests\Unit;

use App\Scheduling\TransferFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class TransferFilesTest extends TestCase
{
    public static function tableFormats(): array
    {
        return [['csv'], ['xlsx']];
    }

    #[DataProvider('tableFormats')]
    public function test_editable_tables_round_trip_as_literal_values(string $format): void
    {
        $codec = new TransferFiles;
        $sheet = ['columns' => ['id', 'name', 'count'], 'rows' => [
            ['id' => '001', 'name' => "=Name,\nNorth", 'count' => '0'],
            ['id' => '002', 'name' => "'+literal", 'count' => ''],
        ]];
        $file = $this->upload($codec->downloadTables(['sections' => $sheet], $format, 'sample'), $format);
        if ($format === 'csv') {
            $this->assertStringContainsString("'=Name,", file_get_contents($file->getPathname()));
        }
        $table = $codec->readTables($file, 'sections')['sections'];
        $this->assertSame($sheet['rows'], $table['rows']);
        $this->assertSame([2, 3], $table['sources']);
        $this->assertSame([null, null], $table['issues']);
    }

    public function test_blank_excel_templates_preserve_each_dataset(): void
    {
        $codec = new TransferFiles;
        $empty = ['columns' => ['code', 'name'], 'rows' => []];
        $file = $this->upload($codec->downloadTables(['subjects' => $empty, 'programs' => $empty], 'xlsx', 'template'), 'xlsx');
        $tables = $codec->readTables($file);
        $this->assertSame(['subjects', 'programs'], array_keys($tables));
        $this->assertSame(['code', 'name'], $tables['subjects']['columns']);
        $this->assertSame([], $tables['programs']['rows']);
    }

    public function test_calendar_round_trip_preserves_ids_times_and_exceptions(): void
    {
        $codec = new TransferFiles;
        $common = ['cardId' => 'teaching-card', 'part' => 0, 'subject' => 'Culture, Ethics', 'section' => 'BSIT 3A',
            'roomId' => 'room-1', 'roomLabel' => 'Room 1', 'day' => 0, 'start' => 9.5, 'end' => 11.0];
        $events = [['id' => 'lecture', 'mode' => 'schedule'] + $common, ['id' => 'quiz', 'mode' => 'exam', 'date' => '2026-11-23'] + $common];
        $file = $this->upload($codec->downloadCalendar($events, '2026-08-01', '2026-12-31', ['2026-11-02'], 'timetable'), 'ics');
        $ical = file_get_contents($file->getPathname());
        $this->assertStringContainsString('FREQ=WEEKLY', $ical);
        $this->assertStringContainsString('UNTIL=', $ical);
        $tables = $codec->readTables($file);
        $this->assertSame('09:30', $tables['class_placements']['rows'][0]['start_time']);
        $this->assertSame('lecture', $tables['class_placements']['rows'][0]['id']);
        $this->assertSame('1', $tables['class_placements']['rows'][0]['weekday']);
        $this->assertSame('room-1', $tables['class_placements']['rows'][0]['room_id']);
        $this->assertSame('2026-11-02', $tables['class_placements']['rows'][0]['excluded_dates']);
        $this->assertSame('2026-11-23', $tables['assessment_placements']['rows'][0]['date']);
    }

    public function test_unsupported_recurrence_has_an_actionable_row_issue(): void
    {
        $input = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:x\r\nDTSTART:20261102T010000Z\r\nDTEND:20261102T020000Z\r\nRRULE:FREQ=DAILY\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
        $tables = (new TransferFiles)->readTables(UploadedFile::fake()->createWithContent('events.ics', $input));
        $this->assertStringContainsString('weekly', strtolower($tables['class_placements']['issues'][0]));
    }

    public function test_duplicate_csv_headers_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        (new TransferFiles)->readTables(UploadedFile::fake()->createWithContent('table.csv', "id,name,name\n1,X,Y\n"), 'subjects');
    }

    public function test_workbook_reports_an_excel_formula_on_its_physical_row(): void
    {
        $file = tmpfile();
        $path = stream_get_meta_data($file)['uri'];
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName('subjects');
            $writer->addRow(Row::fromValues(['id', 'units']));
            $writer->addRow(Row::fromValues(['x', '=1+2']));
            $writer->addRow(Row::fromValues(['y', 3]));
            $writer->close();
            $table = (new TransferFiles)->readTables(new UploadedFile($path, 'example.xlsx', test: true))['subjects'];
            $this->assertStringContainsString('formula', strtolower($table['issues'][0]));
            $this->assertNull($table['issues'][1]);
            $this->assertSame([2, 3], $table['sources']);
        } finally {
            fclose($file);
        }
    }

    public function test_csv_reads_utf8_bom_quoted_header_and_multiline_fields(): void
    {
        $file = UploadedFile::fake()->createWithContent('rows.csv', "\xEF\xBB\xBF\"id\",\"name\"\r\n1,\"Foo,\r\nTown\"\r\n2,North\r\n");
        $table = (new TransferFiles)->readTables($file, 'programs')['programs'];
        $this->assertSame(['id', 'name'], $table['columns']);
        $this->assertSame("Foo,\r\nTown", $table['rows'][0]['name']);
        $this->assertSame([2, 3], $table['sources']);
    }

    public function test_returned_files_are_private_and_scoped(): void
    {
        $codec = new TransferFiles;
        foreach (self::tableFormats() as [$format]) {
            $response = $codec->downloadTables(['sections' => ['columns' => ['id'], 'rows' => []]], $format, 'section-report.'.$format);
            $this->assertTrue($response->headers->hasCacheControlDirective('private'));
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            $this->assertStringContainsString('section-report.'.$format, $response->headers->get('Content-Disposition'));
            $this->upload($response, $format);
        }
    }

    public function test_calendar_flags_an_unknown_zone_and_an_overridden_series(): void
    {
        $start = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n";
        $one = "BEGIN:VEVENT\r\nUID:zone\r\nDTSTART;TZID=Campus-Undefined:20261019T093000\r\nDTEND;TZID=Campus-Undefined:20261019T103000\r\nEND:VEVENT\r\n";
        $weekly = "BEGIN:VEVENT\r\nUID:regular\r\nDTSTART:20261102T010000Z\r\nDTEND:20261102T020000Z\r\nRRULE:FREQ=WEEKLY;COUNT=3\r\nEND:VEVENT\r\n";
        $override = "BEGIN:VEVENT\r\nUID:regular\r\nRECURRENCE-ID:20261109T010000Z\r\nDTSTART:20261109T020000Z\r\nDTEND:20261109T030000Z\r\nEND:VEVENT\r\n";
        $file = UploadedFile::fake()->createWithContent('review.ics', $start.$one.$weekly.$override."END:VCALENDAR\r\n");
        $tables = (new TransferFiles)->readTables($file);
        $this->assertNotNull($tables['assessment_placements']['issues'][0]);
        $this->assertCount(2, array_filter($tables['class_placements']['issues']));
    }

    private function upload(Response $download, string $extension): UploadedFile
    {
        ob_start();
        $download->sendContent();
        $content = ob_get_clean();

        return UploadedFile::fake()->createWithContent('test.'.$extension, $content);
    }
}
