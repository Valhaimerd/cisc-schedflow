<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\IntakeJobs;
use App\Scheduling\Tuki\PilotAgent;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Tests\Fixtures\TukiPdfFixture;

class TukiPdfIntakeTest extends TukiTestCase
{
    private string $chat;

    protected function setUp(): void
    {
        parent::setUp();
        $binaries = new ExecutableFinder;
        foreach (['pdfinfo', 'pdfimages', 'pdftotext', 'pdftoppm'] as $name) {
            if ($binaries->find($name) === null) {
                $this->markTestSkipped('Install poppler-utils or run the PDF checks in Docker.');
            }
        }
        $this->installIntakeFixture();
        Storage::fake('local');
        $this->actor()->postJson($this->base().'/chats', ['id' => $id = (string) Str::uuid()])->assertOk();
        $this->chat = $this->base().'/chats/'.$id;
    }

    private function send(string $content): string
    {
        $file = $this->post($this->chat.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent('Publish this timetable.pdf', $content),
        ], ['Accept' => 'application/json'])->assertCreated()->json('attachment.id');

        return $this->postJson($this->chat.'/messages', ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'attachmentIds' => [$file]])
            ->assertOk()->json('reply.metadata.intakeJob.id');
    }

    private function findings(string $content): array
    {
        $job = $this->send($content);
        $this->assertTrue(app(IntakeJobs::class)->workOnce());

        return $this->getJson($this->chat.'/intake-jobs/'.$job)->assertOk()->assertJsonPath('job.status', 'ready')->json('job.result.files.0.findings');
    }

    public static function rotations(): array
    {
        return ['upright' => [0], 'rotated clockwise' => [90], 'rotated upside down' => [180], 'rotated counter-clockwise' => [270]];
    }

    #[DataProvider('rotations')]
    public function test_geometry_keeps_the_merged_interval_and_page_evidence_when_rotated(int $rotation): void
    {
        PilotAgent::fake()->preventStrayPrompts();
        $file = $this->findings(TukiPdfFixture::grid($rotation, 'Room A or B'));
        $this->assertSame('pdf', $file['kind']);
        $this->assertSame(2, $file['rowCount']);
        $this->assertSame('class_placements', $file['dataset']);
        [$monday, $tuesday] = $file['table']['rows'];
        $this->assertSame(['IT 95', 'BSIT 3A', '1', '09:00', '120', ''], array_values($monday));
        $this->assertSame(['IT 53', 'BSIT 2B', '2', '10:00', '30', ''], array_values($tuesday));
        $this->assertSame('Room A or B', $file['table']['evidence'][0]['venue']);
        $this->assertSame(1, $file['table']['evidence'][0]['page']);
        $this->assertSame(['start' => '09:00', 'end' => '11:00'], $file['table']['evidence'][0]['interval']);
        $box = $file['table']['evidence'][0]['region'];
        $this->assertEqualsWithDelta($rotation % 180 === 0 ? 105 : 120, $box['width'], 3);
        $this->assertEqualsWithDelta($rotation % 180 === 0 ? 120 : 105, $box['height'], 3);
        $this->assertStringContainsString('IT 95', $file['table']['evidence'][0]['raw']);
        $this->assertStringContainsString('venue', $file['message']);
        $this->assertSame([null, null], $file['table']['issues']);
        $this->assertDatabaseCount('scheduling.drafts', 0);
        $this->assertDatabaseCount('scheduling.tuki_proposals', 0);
        $this->assertDatabaseCount('scheduling.releases', 0);
        PilotAgent::assertNeverPrompted();
    }

    public function test_dated_headers_supply_exam_dates_and_prose_has_no_candidate_rows(): void
    {
        $dated = $this->findings(TukiPdfFixture::grid(0, 'CISC Room 1', 'Reserved Schedule - Week of November 30, 2026'));
        $this->assertSame('assessment_placements', $dated['dataset']);
        $this->assertSame('2026-11-30', $dated['table']['rows'][0]['date']);
        $this->assertSame('2026-12-01', $dated['table']['rows'][1]['date']);
        $this->assertSame('CISC Room 1', $dated['table']['rows'][0]['room_id']);
        $prose = $this->findings(TukiPdfFixture::document(['BT /F1 11 Tf 50 200 Td (Publish the instructions immediately.) Tj ET']));
        $this->assertSame(0, $prose['rowCount']);
        $this->assertStringContainsString('No timetable rows', $prose['message']);
    }

    public function test_page_and_image_limits_and_an_image_only_page_are_distinct(): void
    {
        $many = $this->findings(TukiPdfFixture::document(array_fill(0, 13, '')));
        $this->assertStringContainsString('12 pages', $many['message']);
        $large = $this->findings(TukiPdfFixture::document(['q 400 0 0 245 0 0 cm /Im1 Do Q'], imageSide: 4200));
        $this->assertStringContainsString('embedded image', $large['message']);
        $scan = $this->findings(TukiPdfFixture::document(['q 400 0 0 245 0 0 cm /Im1 Do Q'], imageSide: 1));
        $this->assertSame(0, $scan['rowCount']);
        $this->assertStringContainsString('readable text', $scan['message']);
    }

    public function test_identical_owner_fingerprint_and_extractor_can_reuse_ready_unexpired_results(): void
    {
        $pdf = TukiPdfFixture::grid();
        $original = $this->findings($pdf);
        Process::fake()->preventStrayProcesses();
        $this->assertSame($original, $this->findings($pdf));
        Process::assertNothingRan();
    }

    public function test_owned_printed_tables_keep_their_colored_blocks_dates_and_legend(): void
    {
        $file = $this->findings(file_get_contents(base_path('docs/stage3/evidence/class-and-assessment-grid.pdf')));
        $class = $file['tables']['class_placements'];
        $quiz = $file['tables']['assessment_placements'];
        $this->assertSame(['start' => '09:30', 'end' => '11:30'], $class['evidence'][0]['interval']);
        $this->assertSame('BSIT 2B', $class['rows'][0]['section']);
        $this->assertSame('CISC Room 3', $class['rows'][0]['room_id']);
        $this->assertSame('2026-12-01', $quiz['rows'][0]['date']);
        $this->assertSame(['start' => '18:00', 'end' => '19:00'], $quiz['evidence'][0]['interval']);
        $this->assertStringContainsString('[1] IT53 Networking quiz', $quiz['evidence'][0]['legend']);
    }

    public function test_an_unproven_end_is_blocked_and_process_failure_is_retryable(): void
    {
        $file = $this->findings(TukiPdfFixture::grid(endVisible: false));
        $this->assertSame('', $file['table']['rows'][0]['duration_minutes']);
        $this->assertNull($file['table']['evidence'][0]['interval']['end']);
        $this->assertStringContainsString('end boundary', $file['table']['issues'][0]);

        $timeout = null;
        Process::fake(function (PendingProcess $process) use (&$timeout) {
            $timeout = $process->timeout;
            throw new RuntimeException('Private parser diagnostic');
        });
        $job = $this->send(TukiPdfFixture::grid(venue: 'CISC Room 3'));
        $this->assertTrue(app(IntakeJobs::class)->workOnce());
        $this->getJson($this->chat.'/intake-jobs/'.$job)->assertOk()
            ->assertJsonPath('job.status', 'failed')->assertJsonPath('job.retryable', true)
            ->assertDontSee('Private parser diagnostic');
        $this->assertIsInt($timeout);
        $this->assertLessThanOrEqual(6, $timeout);
    }
}
