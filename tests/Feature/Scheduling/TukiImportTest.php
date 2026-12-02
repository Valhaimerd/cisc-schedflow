<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\IntakeJobs;
use App\Scheduling\Tuki\Proposals;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TukiImportTest extends TukiTestCase
{
    private const TERM_PATH = '/schedules/terms/'.self::TERM;

    private const TRANSFER = self::TERM_PATH.'/transfer';

    private const PROPOSALS = self::TERM_PATH.'/tuki/proposals';

    private const INCOMPLETE = "id,card_id,part,room_id,weekday,start_time\np1,lecture,0,,Monday,10:00\n";

    private const NOTES = "Fictional Room List\n\nIT 95 | BSIT 3A | Monday | 10:00-13:00 | CISC Room 1\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 1));
        $this->installIntakeFixture();
        Storage::fake('local');
        DB::connection()->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock', fn ($id) => null, 1);
        foreach (['starts_on', 'ends_on', 'early_close_on', 'finalized_at'] as $column) {
            DB::statement("alter table scheduling.terms add column $column text");
        }
        DB::table('scheduling.terms')->where('id', self::TERM)->update(['starts_on' => '2026-08-01', 'ends_on' => '2026-12-31']);
        DB::statement('alter table scheduling.drafts add column updated_at text');
        DB::statement('alter table scheduling.drafts add column updated_by text');
        DB::statement('create table scheduling.term_non_teaching_dates (term_id text, date text)');
        DB::statement('create table scheduling.term_faculty (term_id text, id text, name text, cisc integer, active integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text, unique(subject_id,effective_order))');
        DB::statement('create table scheduling.transfer_batches (id text primary key, term_id text, actor_id text, session_hash text, expected_revision integer, source_hash text, created_at text, expires_at text, review text, selection_hash text, result text)');
        DB::statement('create table scheduling.transfer_sources (term_id text, issuer text, dataset text, venue text, version text, members text, batch_id text, primary key(term_id,issuer,dataset,venue))');
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher-a', 'name' => 'Fictional A', 'active' => true, 'cisc' => true]);
        $this->actor()->withCookie(config('session.cookie'), session()->getId())->withCredentials();
        $this->postJson(self::TERM_PATH.'/commands', ['expectedRevision' => 8, 'action' => 'schedule', 'input' => [
            'cards' => [['id' => 'lecture', 'mode' => 'schedule', 'subject' => 'Research Methods for IT', 'label' => 'IT 95',
                'subjectId' => 'curriculum:it95', 'section' => 'BSIT 3A', 'sectionId' => 'bsit3a', 'instructor' => 'Fictional A',
                'students' => null, 'parts' => [180], 'components' => ['faculty' => 'teacher-a', 'subject' => 'curriculum:it95', 'section' => 'bsit3a']]],
            'entries' => [['id' => 'p1', 'cardId' => 'lecture', 'part' => 0, 'roomId' => 'g3', 'day' => 0, 'start' => 9]],
        ]])->assertOk()->assertJsonPath('revision', 9);
    }

    private function intake(string $name, string $content, ?string $chatId = null): array
    {
        if ($chatId === null) {
            $this->postJson($this->base().'/chats', ['id' => $chatId = (string) Str::uuid()])->assertOk();
        }
        $path = $this->base().'/chats/'.$chatId;
        $attachmentId = $this->post($path.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ], ['Accept' => 'application/json'])->assertCreated()->json('attachment.id');
        $jobId = $this->postJson($path.'/messages', ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'attachmentIds' => [$attachmentId]])
            ->assertOk()->json('reply.metadata.intakeJob.id');
        $this->assertTrue(app(IntakeJobs::class)->workOnce());

        return compact('chatId', 'jobId', 'attachmentId');
    }

    private function review(array $intake, array $edits = [])
    {
        return $this->post(self::TRANSFER.'/review', ['intake' => json_encode($intake, JSON_THROW_ON_ERROR),
            'edits' => json_encode($edits, JSON_THROW_ON_ERROR)], ['Accept' => 'application/json']);
    }

    public function test_csv_evidence_can_be_corrected_and_staged_once_with_explicit_consent(): void
    {
        $intake = $this->intake('incomplete.csv', self::INCOMPLETE);
        $this->review($intake)->assertOk()->assertJsonPath('intake.attachmentId', $intake['attachmentId'])
            ->assertJsonPath('rows.0.status', 'blocked')->assertJsonPath('rows.0.evidence.cells.room_id', 'D');
        $corrected = $this->review($intake, ['class_placements:2' => ['room_id' => 'g3']])->assertOk()
            ->assertJsonPath('rows.0.status', 'update')->assertJsonPath('rows.0.evidence.raw.room_id', '')->json();
        $key = $corrected['rows'][0]['key'];
        $input = ['reviewId' => $corrected['reviewId'], 'selected' => [$key]];
        $this->postJson(self::TRANSFER.'/apply', $input)->assertUnprocessable();
        $input['updates'] = [$key];
        $reply = $this->postJson(self::TRANSFER.'/apply', $input)->assertOk()->assertJsonPath('staged', true)->assertJsonPath('proposal.version', 1)->json();
        $this->postJson(self::TRANSFER.'/apply', $input)->assertExactJson($reply);
        $this->postJson(self::TRANSFER.'/apply', array_replace($input, ['selected' => [], 'updates' => []]))->assertConflict();
        $this->assertDatabaseCount(Proposals::TABLE, 1);
        $this->assertDatabaseHas('scheduling.transfer_batches', ['id' => $corrected['reviewId'], 'result' => null]);
        $this->assertEquals(9, json_decode(DB::table('scheduling.drafts')->value('state'), true)['entries'][0]['start']);

        $review = $this->getJson(self::PROPOSALS)->assertOk()->json('pending');
        $this->assertStringContainsString('"kind":"csv"', json_encode($review['transfers'], JSON_THROW_ON_ERROR));
        $this->postJson(self::PROPOSALS.'/'.$reply['proposal']['id'].'/decision', [
            'requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'approve',
        ])->assertOk();
        $this->assertEquals(10, json_decode(DB::table('scheduling.drafts')->value('state'), true)['entries'][0]['start']);
        $this->assertSame(1, DB::table('scheduling.transfer_batches')->whereNotNull('result')->count());
        $this->postJson(self::TRANSFER.'/apply', $input)->assertExactJson($reply);

        $reupload = $this->intake('incomplete.csv', self::INCOMPLETE, $intake['chatId']);
        $newReview = $this->review($reupload, ['class_placements:2' => ['room_id' => 'g3']])->assertOk()
            ->assertJsonPath('rows.0.status', 'unchanged')->json();
        $this->postJson(self::TRANSFER.'/apply', ['reviewId' => $newReview['reviewId'], 'selected' => []])
            ->assertOk()->assertJsonPath('staged', false);
        $this->assertDatabaseCount(Proposals::TABLE, 1);
        $this->assertDatabaseCount('scheduling.releases', 0);
    }

    public function test_private_review_cannot_reuse_foreign_or_stale_evidence(): void
    {
        $intake = $this->intake('notes.txt', self::NOTES);
        $job = DB::table(IntakeJobs::TABLE)->where('id', $intake['jobId']);
        $job->update(['owner_id' => (string) Str::uuid()]);
        $this->review($intake)->assertNotFound();
        $job->update(['owner_id' => self::OWNER]);
        $this->review(array_replace($intake, ['attachmentId' => (string) Str::uuid()]))->assertNotFound();
        $this->review(array_replace($intake, ['chatId' => (string) Str::uuid()]))->assertNotFound();

        $review = $this->review($intake, ['class_placements:3' => ['card_id' => 'lecture', 'room_id' => 'g3']])->assertOk()
            ->assertJsonPath('rows.0.evidence.line', 3)->json();
        $key = $review['rows'][0]['key'];
        $input = ['reviewId' => $review['reviewId'], 'selected' => [$key], 'updates' => [$key]];
        DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');
        $this->postJson(self::TRANSFER.'/apply', $input)->assertConflict();
        $this->review($intake)->assertConflict();
        $this->assertDatabaseCount(Proposals::TABLE, 0);
        $this->assertEquals(9, json_decode(DB::table('scheduling.drafts')->value('state'), true)['entries'][0]['start']);
        $this->assertDatabaseCount('scheduling.releases', 0);
    }

    public function test_matching_slot_still_requires_source_duration_to_match_the_card(): void
    {
        $intake = $this->intake('shortened.txt', "IT 95 | BSIT 3A | Monday | 09:00-10:00 | g3\n");

        $this->review($intake)->assertOk()->assertJsonPath('rows.0.status', 'blocked')
            ->assertJsonPath('rows.0.message', 'The source duration differs from the card part.')
            ->assertJsonPath('rows.0.evidence.line', 1);
        $this->assertDatabaseCount(Proposals::TABLE, 0);
    }
}
