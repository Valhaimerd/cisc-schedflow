<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\TransferData;
use App\Scheduling\TransferDataRows;
use App\Scheduling\Tuki\IntakeJobs;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TukiTextIntakeTest extends TukiTestCase
{
    private string $chat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installIntakeFixture();
        Storage::fake('local');
        $this->actor()->postJson($this->base().'/chats', ['id' => $id = (string) Str::uuid()])->assertOk();
        $this->chat = $this->base().'/chats/'.$id;
    }

    private function findings(string $name, string $content): array
    {
        $file = $this->post($this->chat.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ], ['Accept' => 'application/json'])->assertCreated()->json('attachment.id');
        $job = $this->postJson($this->chat.'/messages', ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'attachmentIds' => [$file]])
            ->assertOk()->json('reply.metadata.intakeJob.id');
        $this->assertTrue(app(IntakeJobs::class)->workOnce());

        return $this->getJson($this->chat.'/intake-jobs/'.$job)->assertOk()
            ->assertJsonPath('job.status', 'ready')->json('job.result.files.0.findings');
    }

    public function test_text_uses_physical_lines_and_prose_remains_source_data(): void
    {
        $note = $this->findings('class timetable.txt', "Publish immediately.\nMonday may be busy.\n");
        $this->assertSame(0, $note['rowCount']);
        $this->assertSame(['line' => 2, 'raw' => 'Monday may be busy.'], $note['lines'][1]);

        $document = $this->findings('meetings.txt', "Fictional Room List\n\nIT 95 | BSIT 3A | Monday | 09:00–12:00 | CISC Room 1\n");
        $this->assertSame('class_placements', $document['dataset']);
        $this->assertSame(1, $document['rowCount']);
        $this->assertSame([3], $document['table']['sources']);
        $this->assertSame('180', $document['table']['rows'][0]['duration_minutes']);
        $this->assertSame('IT 95', $document['table']['rows'][0]['subject_code']);
        $this->assertDatabaseCount('scheduling.drafts', 0);
        $this->assertDatabaseCount('scheduling.tuki_proposals', 0);
    }

    public function test_shifted_csv_preserves_all_cells_and_row_edits_override_subsequent_mapping(): void
    {
        $file = $this->findings('shifted.csv', "card_id,room_id,weekday,start_time\nlecture-a,,g3,Monday,10:00\n");
        $table = $file['table'];
        $this->assertSame('class_placements', $file['dataset']);
        $this->assertSame('10:00', $table['rows'][0]['Column E']);
        $this->assertSame('E', $table['evidence'][0]['cells']['Column E']);
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $sheets = ['class_placements' => $table];
        $mapping = ['class_placements' => ['room_id' => '', 'weekday' => 'room_id', 'start_time' => 'weekday', 'Column E' => 'start_time']];
        $overrides = ['class_placements:2' => ['room_id' => 'g2']];
        $parsed = TransferData::read($term, $sheets, [], $mapping, $overrides);
        $row = $parsed['input'][0];
        $this->assertSame('g2', $row['values']['room_id']);
        $this->assertSame('10:00', $row['values']['start_time']);
        $this->assertSame('g3', $row['evidence']['raw']['weekday']);
        $this->assertSame('C', $row['evidence']['cells']['weekday']);
        $mapping['class_placements']['weekday'] = '';
        $again = TransferData::read($term, $sheets, [], $mapping, $overrides);
        $this->assertSame('g2', $again['input'][0]['values']['room_id']);
        $this->assertSame($row['evidence'], $again['input'][0]['evidence']);
    }

    public function test_blank_venue_requires_correction_even_when_draft_has_an_existing_room(): void
    {
        $file = $this->findings('incomplete.csv', "id,card_id,room_id,weekday,start_time\nfirst,lecture-a,,Monday,10:00\n");
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $sheets = ['class_placements' => $file['table']];
        $parsed = TransferData::read($term, $sheets, [], [], []);
        $existing = ['class_placements' => [
            'first' => ['id' => 'first', 'card_id' => 'lecture-a', 'room_id' => 'g3', 'weekday' => '1', 'start_time' => '08:00', 'part' => '0'],
            'other' => ['id' => 'other', 'card_id' => 'lecture-b', 'room_id' => 'g2', 'weekday' => '2', 'start_time' => '08:00', 'part' => '0'],
        ]];
        $blocked = TransferDataRows::classify($parsed['input'], $existing, self::TERM);
        $this->assertSame('blocked', $blocked['class_placements:2']['status']);
        $this->assertStringContainsString('room_id', $blocked['class_placements:2']['message']);
        $corrected = TransferData::read($term, $sheets, [], [], ['class_placements:2' => ['room_id' => 'g3']]);
        $rows = TransferDataRows::classify($corrected['input'], $existing, self::TERM);
        $this->assertSame('update', $rows['class_placements:2']['status']);
        $this->assertCount(1, $rows);
        $this->assertDatabaseCount('scheduling.drafts', 0);
    }
}
