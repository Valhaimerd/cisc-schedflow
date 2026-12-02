<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\TransferCalendar;
use App\Scheduling\TransferData;
use App\Scheduling\TransferFiles;
use App\Scheduling\Tuki\Proposals;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TransferDataTest extends TestCase
{
    private const TERM = 'a6731091-5853-44f0-95dc-ad570dae3eb1';

    private const ACTOR = 'a6731091-5853-44f0-95dc-ad570dae3eb2';

    private const URL = '/schedules/terms/'.self::TERM.'/transfer';

    protected function setUp(): void
    {
        parent::setUp();
        config(['scheduling.enabled' => true, 'scheduling.registrar_id' => self::ACTOR]);
        $this->travelTo(now('Asia/Manila')->setDate(2026, 11, 30));
        DB::connection()->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock', fn ($id) => null, 1);
        DB::statement("attach database ':memory:' as scheduling");
        DB::statement('create table scheduling.terms (id text primary key, academic_year_start integer, semester integer, starts_on text, ends_on text, early_close_on text, finalized_at text, calendar_confirmed integer, revision integer)');
        DB::statement('create table scheduling.drafts (term_id text primary key, state text, updated_at text, updated_by text)');
        DB::statement('create table scheduling.term_faculty (term_id text, id text, name text, cisc integer, active integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text, unique(subject_id,effective_order))');
        DB::statement('create table scheduling.transfer_batches (id text primary key, term_id text, actor_id text, session_hash text, expected_revision integer, source_hash text, created_at text, expires_at text, review text, selection_hash text, result text)');
        DB::statement('create table scheduling.transfer_sources (term_id text, issuer text, dataset text, venue text, version text, members text, batch_id text, primary key(term_id,issuer,dataset,venue))');
        DB::statement('create table scheduling.term_non_teaching_dates (term_id text, date text)');
        DB::table('scheduling.terms')->insert([
            'id' => self::TERM, 'academic_year_start' => 2026, 'semester' => 1, 'starts_on' => '2026-08-01',
            'ends_on' => '2026-12-31', 'early_close_on' => '2026-12-01', 'calendar_confirmed' => true, 'revision' => 1,
        ]);
    }

    public function test_first_export_and_review_see_standard_cards_before_anyone_opens_the_editor(): void
    {
        config(['scheduling.standard_cards' => true]);
        $this->signIn();
        $summary = $this->getJson(self::URL.'/data?format=summary&datasets[]=class_cards')->assertOk()->json();
        $this->assertGreaterThan(0, $summary['counts']['class_cards']);
        $this->assertSame(1, $summary['revision']);
        $file = $this->get(self::URL.'/data?format=xlsx&datasets[]=class_cards')->assertOk()->baseResponse->getFile()->getPathname();
        try {
            $review = $this->post(self::URL.'/review', ['file' => new UploadedFile($file, 'classes.xlsx', null, null, true)], ['Accept' => 'application/json'])->assertOk()->json();
            $this->assertCount($summary['counts']['class_cards'], $review['rows']);
            $this->assertSame(['unchanged'], array_values(array_unique(array_column($review['rows'], 'status'))));
            $this->assertSame(0, DB::table('scheduling.drafts')->count());
        } finally {
            unlink($file);
        }
    }

    public function test_access_and_scoped_review_only_write_on_apply_and_exact_retry_is_safe(): void
    {
        $this->getJson(self::URL.'/data?datasets[]=programs&format=csv')->assertUnauthorized();
        $this->postJson(self::URL.'/review')->assertUnauthorized();
        $this->postJson(self::URL.'/apply')->assertUnauthorized();
        $this->signIn();
        $review = $this->review('programs', "code,name\nDEMO,Example program\n")->assertOk()->json();
        $this->assertSame('ready', $review['rows'][0]['status']);
        $this->assertDatabaseCount('scheduling.drafts', 0);
        $body = ['reviewId' => $review['reviewId'], 'selected' => [$review['rows'][0]['key']], 'updates' => []];
        $result = $this->postJson(self::URL.'/apply', $body)->assertOk()->assertJsonPath('applied', 1)->assertJsonPath('revision', 2)->json();
        $this->postJson(self::URL.'/apply', $body)->assertExactJson($result);
        $this->postJson(self::URL.'/apply', array_replace($body, ['selected' => []]))->assertConflict();
        $this->assertDatabaseHas('scheduling.transfer_batches', ['id' => $review['reviewId'], 'review' => null]);
        $again = $this->review('programs', "code,name\nDEMO,Example program\n")->assertOk()->assertJsonPath('rows.0.status', 'unchanged')->json();
        $this->postJson(self::URL.'/apply', ['reviewId' => $again['reviewId'], 'selected' => []])->assertOk()->assertJsonPath('revision', 2);
        $this->pendingImportFixture();
        $this->postJson(self::URL.'/apply', $body)->assertExactJson($result);
    }

    public function test_stale_review_and_blocked_rows_preserve_the_draft(): void
    {
        $this->signIn();
        $review = $this->review('subjects', "code,name,units,has_lab\nDEMO,Sample subject,3,yes\nBAD,Invalid lab,2,yes\n")->assertOk()->json();
        $this->assertSame(['ready', 'blocked'], array_column($review['rows'], 'status'));
        $this->assertDatabaseCount('scheduling.subject_revisions', 0);
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => array_column($review['rows'], 'key')])->assertUnprocessable();
        $this->assertDatabaseCount('scheduling.subject_revisions', 0);
        DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => [$review['rows'][0]['key']]])->assertConflict();
        $this->assertDatabaseCount('scheduling.subject_revisions', 0);
    }

    public function test_program_update_requires_explicit_approval_and_omissions_preserve_other_programs(): void
    {
        $this->signIn();
        $review = $this->review('programs', "code,name\nBSACCY,Revised accountancy\n")->assertOk()->assertJsonPath('rows.0.status', 'update')->json();
        $key = $review['rows'][0]['key'];
        $body = ['reviewId' => $review['reviewId'], 'selected' => [$key]];
        $this->postJson(self::URL.'/apply', $body)->assertUnprocessable();
        $this->postJson(self::URL.'/apply', $body + ['updates' => [$key]])->assertOk();
        $setup = json_decode(DB::table('scheduling.drafts')->value('state'), true)['setup'];
        $this->assertEquals('Revised accountancy', array_column($setup['programs'], 'name', 'code')['BSACCY']);
        $this->assertArrayHasKey('BSEE', array_column($setup['programs'], 'name', 'code'));
    }

    public function test_one_workbook_builds_all_seven_datasets_then_round_trips_without_creating_duplicates(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $draft = json_decode(DB::table('scheduling.drafts')->value('state'), true);
        $this->assertCount(2, $draft['cards']);
        $this->assertCount(2, $draft['entries']);
        $this->assertSame('g3', $draft['entries'][0]['roomId']);
        $this->assertSame('2026-11-30', $draft['entries'][1]['date']);
        $export = $this->get(self::URL.'/data?'.http_build_query(['format' => 'xlsx', 'datasets' => array_keys(TransferData::COLUMNS)]))->assertOk();
        $file = $export->baseResponse->getFile()->getPathname();
        try {
            $review = $this->post(self::URL.'/review', ['file' => new UploadedFile($file, 'roundtrip.xlsx', null, null, true)], ['Accept' => 'application/json'])->assertOk()->json();
            $this->assertSame(['unchanged'], array_values(array_unique(array_column($review['rows'], 'status'))), json_encode(array_values(array_filter($review['rows'], fn ($r) => $r['status'] !== 'unchanged'))));
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => []])->assertOk()->assertJsonPath('revision', 2);
    }

    public function test_unchecked_parent_blocks_atomic_apply_and_reports_a_room_conflict(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $rows = [
            'class_cards' => [['id' => 'second', 'subject_code' => 'TR 10', 'section' => 'BSIT 1B', 'instructor' => 'Fixture Teacher', 'part_minutes' => '180']],
            'class_placements' => [['id' => 'second-placement', 'card_id' => 'second', 'part' => '0', 'room_id' => 'g3', 'weekday' => '1', 'start_time' => '09:00']],
        ];
        $review = $this->workbook($rows);
        $this->assertSame('ready', $review['rows'][0]['status']);
        $this->assertSame('blocked', $review['rows'][1]['status']);
        $rows['class_placements'][0]['start_time'] = '15:00';
        $review = $this->workbook($rows);
        $this->assertSame('ready', $review['rows'][1]['status']);
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => [$review['rows'][1]['key']]])
            ->assertUnprocessable();
        $this->assertSame(2, DB::table('scheduling.terms')->value('revision'));
    }

    public function test_complete_issuer_scope_replacement_preserves_unrelated_records_and_rejects_orphaning_a_quiz(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $source = ['issuer' => 'Department X', 'dataset' => 'class_placements', 'venue' => 'g3', 'version' => 'v1', 'previousVersion' => '', 'complete' => true];
        $header = "id,card_id,part,room_id,weekday,start_time\n";
        $file = $header."p1,lecture,0,g3,1,09:00\n";
        $review = $this->review('class_placements', $file, ['source' => json_encode($source)])->assertOk()->json();
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => []])->assertOk()->assertJsonPath('revision', 2);
        $this->assertDatabaseHas('scheduling.transfer_sources', ['issuer' => 'department x', 'version' => 'v1']);
        $foreign = array_replace($source, ['issuer' => 'Department Y', 'venue' => 'g2']);
        $this->review('class_placements', str_replace(',g3,', ',g2,', $file), ['source' => $foreign])
            ->assertOk()->assertJsonPath('rows.0.status', 'blocked');
        $source['version'] = 'v2';
        $source['previousVersion'] = 'v1';
        $review = $this->review('class_placements', $header, ['source' => json_encode($source)])->assertOk()->json();
        $this->assertSame('blocked', $review['rows'][0]['status']);
        $this->assertStringContainsString('Built Assessment Card', $review['rows'][0]['message']);
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => []])->assertUnprocessable();
        $this->assertSame('v1', DB::table('scheduling.transfer_sources')->value('version'));
        $source['previousVersion'] = 'unknown';
        $this->review('class_placements', $file, ['source' => json_encode($source)])->assertConflict();
    }

    public function test_source_withdrawal_requires_explicit_approval_and_removes_only_its_booking(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $source = ['issuer' => 'Dept X', 'dataset' => 'assessment_placements', 'venue' => 'g3', 'version' => 'r1', 'complete' => true];
        $header = "id,card_id,part,room_id,weekday,start_time,date\n";
        $review = $this->review('assessment_placements', $header."p2,quiz,0,g3,1,09:00,2026-11-30\n", ['source' => $source])->assertOk()->json();
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => []])->assertOk()->assertJsonPath('revision', 2);
        $source['previousVersion'] = 'r1';
        $source['version'] = 'r2';
        $next = $this->review('assessment_placements', $header, ['source' => $source])->assertOk()->assertJsonPath('rows.0.status', 'update')->json();
        $key = $next['rows'][0]['key'];
        $body = ['reviewId' => $next['reviewId'], 'selected' => [$key]];
        $this->postJson(self::URL.'/apply', $body)->assertUnprocessable();
        $this->postJson(self::URL.'/apply', $body + ['updates' => [$key]])->assertOk()->assertJsonPath('applied', 1);
        $draft = json_decode(DB::table('scheduling.drafts')->value('state'), true);
        $this->assertSame(['p1'], array_column($draft['entries'], 'id'));
        $this->assertSame(['lecture', 'quiz'], array_column($draft['cards'], 'id'));
        $this->assertDatabaseHas('scheduling.transfer_sources', ['issuer' => 'dept x', 'version' => 'r2']);
    }

    public function test_pending_manual_import_pins_consent_and_commits_partial_and_complete_effects_once(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $proposal = $this->pendingImportFixture();
        $partialFile = "id,card_id,part,room_id,weekday,start_time\np1,lecture,0,g3,1,10:00\n";
        $review = $this->review('class_placements', $partialFile, ['proposal' => json_encode($proposal)])
            ->assertOk()->assertJsonPath('proposal.version', 1)->json();
        $this->assertSame('update', $review['rows'][0]['status']);
        $request = ['reviewId' => $review['reviewId'], 'selected' => [$key = $review['rows'][0]['key']], 'proposal' => $proposal];
        $this->postJson(self::URL.'/apply', $request)->assertUnprocessable();
        $request['updates'] = [$key];
        $receipt = $this->postJson(self::URL.'/apply', $request)->assertOk()->assertJsonPath('proposal.version', 2)->json();
        $this->postJson(self::URL.'/apply', $request)->assertExactJson($receipt);
        $this->postJson(self::URL.'/apply', array_replace($request, ['selected' => []]))->assertConflict();
        $this->assertDatabaseHas('scheduling.transfer_batches', ['id' => $review['reviewId'], 'result' => null]);
        $this->assertEquals([9, 9], array_column(json_decode(DB::table('scheduling.drafts')->value('state'), true)['entries'], 'start'));

        $source = ['issuer' => 'Department fixture', 'dataset' => 'class_placements', 'venue' => 'g3',
            'version' => 'r1', 'previousVersion' => '', 'complete' => true];
        $complete = $this->review('class_placements', $partialFile, ['source' => $source, 'proposal' => json_encode($receipt['proposal'])])
            ->assertOk()->assertJsonPath('rows.0.status', 'unchanged')->json();
        $this->postJson(self::URL.'/apply', ['reviewId' => $complete['reviewId'], 'selected' => [], 'proposal' => $receipt['proposal']])
            ->assertOk()->assertJsonPath('proposal.version', 3);
        $this->assertDatabaseCount('scheduling.transfer_sources', 0);

        $source['previousVersion'] = 'r1';
        $source['version'] = 'r2';
        $withdrawal = $this->review('class_placements', "id,card_id,part,room_id,weekday,start_time\n",
            ['source' => $source, 'proposal' => json_encode(['id' => $proposal['id'], 'version' => 3])])
            ->assertOk()->assertJsonPath('rows.0.status', 'blocked')->json();
        $this->assertStringContainsString('Built Assessment Card', $withdrawal['rows'][0]['message']);
        $reviewUrl = '/schedules/terms/'.self::TERM.'/tuki/proposals';
        $this->getJson($reviewUrl)->assertOk()->assertJsonPath('pending.transfers.0.actor', 'registrar');
        DB::table('scheduling.transfer_batches')->where('id', $review['reviewId'])->delete();
        $this->postJson(self::URL.'/apply', $request)->assertExactJson($receipt);
        $this->postJson(self::URL.'/apply', array_replace($request, ['proposal' => $receipt['proposal']]))->assertConflict();
        $decision = ['requestId' => (string) Str::uuid(), 'version' => 3, 'decision' => 'approve'];
        $this->postJson($reviewUrl.'/'.$proposal['id'].'/decision', $decision)->assertOk()->assertJsonPath('receipt.revision', 3);
        $this->postJson($reviewUrl.'/'.$proposal['id'].'/decision', $decision)->assertOk()->assertJsonPath('receipt.revision', 3);
        $this->assertDatabaseHas('scheduling.transfer_sources', ['version' => 'r1', 'batch_id' => $complete['reviewId']]);
        $this->assertSame(3, DB::table('scheduling.transfer_batches')->whereNotNull('result')->count());
        $this->postJson(self::URL.'/apply', $request)->assertExactJson($receipt);
        $draft = json_decode(DB::table('scheduling.drafts')->value('state'), true);
        $this->assertArrayNotHasKey('transferEffects', $draft);
        $this->assertEquals([10, 9], array_column($draft['entries'], 'start'));
    }

    public function test_stale_candidate_transfer_cannot_apply_and_decline_discards_all_effects(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $proposal = $this->pendingImportFixture();
        $file = "code,name,units,has_lab\nDEMO,Fixture subject,3,no\n";
        $request = ['proposal' => json_encode($proposal)];
        $a = $this->review('subjects', $file, $request)->assertOk()->json();
        $b = $this->review('subjects', $file, $request)->assertOk()->json();
        $body = ['selected' => [$a['rows'][0]['key']], 'proposal' => $proposal];
        $before = DB::table('scheduling.subject_revisions')->count();
        $this->postJson(self::URL.'/apply', $body + ['reviewId' => $a['reviewId']])->assertOk()->assertJsonPath('proposal.version', 2);
        $this->postJson(self::URL.'/apply', $body + ['reviewId' => $b['reviewId']])->assertConflict();
        $this->assertSame($before, DB::table('scheduling.subject_revisions')->count());
        $this->postJson('/schedules/terms/'.self::TERM.'/tuki/proposals/'.$proposal['id'].'/decision',
            ['requestId' => (string) Str::uuid(), 'version' => 2, 'decision' => 'decline'])->assertOk()->assertJsonPath('receipt.revision', 2);
        $this->assertSame($before, DB::table('scheduling.subject_revisions')->count());
        $this->assertDatabaseHas('scheduling.transfer_batches', ['id' => $a['reviewId'], 'result' => null]);
        $this->assertDatabaseCount('scheduling.transfer_sources', 0);
    }

    private function pendingImportFixture(): array
    {
        config(['tuki.enabled' => true]);
        DB::statement("create table scheduling.tuki_proposals (generation integer primary key, id text unique, owner_id text, term_id text,
            chat_id text, status text, version integer, base_revision integer, baseline text, initial text, candidate text, command text, adjustments text,
            created_at text, decision_request text, decision_version integer, decision_receipt text, decided_at text)");
        $id = (string) Str::uuid();
        $draft = DB::table('scheduling.drafts')->value('state');
        DB::table(Proposals::TABLE)->insert(['generation' => 1, 'id' => $id, 'owner_id' => self::ACTOR, 'term_id' => self::TERM,
            'chat_id' => (string) Str::uuid(), 'status' => 'pending', 'version' => 1, 'base_revision' => 2,
            'baseline' => $draft, 'initial' => $draft, 'candidate' => $draft, 'command' => '{}', 'adjustments' => '[]', 'created_at' => now()]);

        return ['id' => $id, 'version' => 1];
    }

    public function test_calendar_round_trip_and_partial_series_is_flagged_even_when_times_match(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $draft = json_decode(DB::table('scheduling.drafts')->value('state'), true);
        $entries = $draft['entries'];
        $holidays = ['2026-08-03'];
        DB::table('scheduling.term_non_teaching_dates')->insert(['term_id' => self::TERM, 'date' => $holidays[0]]);
        $calendar = (new TransferCalendar)->write($entries, '2026-08-01', '2026-12-31', $holidays, [], self::TERM);
        $upload = fn ($ics) => $this->post(self::URL.'/review', ['file' => UploadedFile::fake()->createWithContent('bookings.ics', $ics)], ['Accept' => 'application/json'])->assertOk()->json();
        $review = $upload($calendar);
        $this->assertSame(['unchanged', 'unchanged'], array_column($review['rows'], 'status'), json_encode($review['rows']));
        $partial = $upload(str_replace('UNTIL=20261231', 'UNTIL=20261130', $calendar));
        $statuses = array_column($partial['rows'], 'status', 'dataset');
        $this->assertSame('blocked', $statuses['class_placements']);
        $this->assertSame('unchanged', $statuses['assessment_placements']);
    }

    public function test_template_counts_version_and_source_identity_survive_round_trip(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $this->getJson(self::URL.'/data?format=summary&datasets[]=class_cards&datasets[]=assessment_cards')->assertOk()
            ->assertExactJson(['counts' => ['class_cards' => 1, 'assessment_cards' => 1], 'revision' => 2]);
        $this->getJson(self::URL.'/data?format=csv&datasets[]=assessment_cards&version=1')->assertConflict();
        $template = $this->get(self::URL.'/data?format=xlsx&datasets[]=class_cards&template=1&version=2')->assertOk();
        $file = $template->baseResponse->getFile()->getPathname();
        try {
            $review = $this->post(self::URL.'/review', ['file' => new UploadedFile($file, 'blank.xlsx', null, null, true)], ['Accept' => 'application/json'])->assertOk()->json();
            $this->assertSame([], $review['rows']);
            $this->assertSame([['name' => 'class_cards', 'count' => 0]], $review['sheets']);
        } finally {
            unlink($file);
        }
        $this->review('assessment_cards', "source_card_id,assessment_type\nlecture,Quiz\n")->assertOk()->assertJsonPath('rows.0.status', 'unchanged');
        $review = $this->review('programs', "code,name,source_revision\nOLD,Departed,1\n")->assertOk()->assertJsonPath('rows.0.status', 'update')->json();
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => [$review['rows'][0]['key']]])->assertUnprocessable();
    }

    public function test_editable_assessment_sheet_uses_the_date_for_older_placements_and_round_trips(): void
    {
        $this->signIn();
        $this->seedWorkbook();
        $draft = json_decode(DB::table('scheduling.drafts')->value('state'), true);
        foreach ($draft['entries'] as &$entry) {
            if ($entry['id'] === 'p2') {
                $entry['day'] = 6;
            }
        }
        unset($entry);
        DB::table('scheduling.drafts')->update(['state' => json_encode($draft)]);

        $csv = $this->get(self::URL.'/data?format=csv&datasets[]=assessment_placements')->assertOk()->streamedContent();
        $this->assertStringContainsString('p2,quiz,0,g3,1,09:00,2026-11-30', $csv);
        $this->review('assessment_placements', $csv)->assertOk()->assertJsonPath('rows.0.status', 'unchanged');
    }

    private function seedWorkbook(): void
    {
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher', 'name' => 'Fixture Teacher', 'active' => true, 'cisc' => true]);
        $rows = ['programs' => [['code' => 'TEST', 'name' => 'Fixture program']],
            'sections' => [['program_code' => 'TEST', 'year' => '1', 'letter' => 'A']],
            'subjects' => [['code' => 'TR 10', 'name' => 'Transfer workshop', 'units' => '3', 'has_lab' => 'no']],
            'class_cards' => [['id' => 'lecture', 'subject_code' => 'TR 10', 'section' => 'TEST 1A', 'instructor' => 'Fixture Teacher', 'part_minutes' => '180']],
            'class_placements' => [['id' => 'p1', 'card_id' => 'lecture', 'part' => '0', 'room_id' => 'g3', 'weekday' => '1', 'start_time' => '09:00']],
            'assessment_cards' => [['id' => 'quiz', 'source_card_id' => 'lecture', 'assessment_type' => 'Quiz', 'part_minutes' => '60']],
            'assessment_placements' => [['id' => 'p2', 'card_id' => 'quiz', 'part' => '0', 'room_id' => 'g3', 'weekday' => '1', 'start_time' => '09:00', 'date' => '2026-11-30']]];
        $review = $this->workbook($rows);
        $this->assertSame(['ready'], array_values(array_unique(array_column($review['rows'], 'status'))), json_encode($review['rows']));
        $this->postJson(self::URL.'/apply', ['reviewId' => $review['reviewId'], 'selected' => array_column($review['rows'], 'key')])->assertOk()->assertJsonPath('applied', 7);
    }

    private function workbook(array $rows): array
    {
        $tables = [];
        foreach ($rows as $type => $records) {
            $tables[$type] = ['columns' => TransferData::COLUMNS[$type], 'rows' => $records];
        }
        $response = (new TransferFiles)->downloadTables($tables, 'xlsx', 'test-batch');
        $path = $response->getFile()->getPathname();
        try {
            return $this->post(self::URL.'/review', ['file' => new UploadedFile($path, 'handoff.xlsx', null, null, true)], ['Accept' => 'application/json'])->assertOk()->json();
        } finally {
            unlink($path);
        }
    }

    private function signIn(): void
    {
        $this->withSession(['schedule_registrar' => ['email' => 'registrar1@cisc.schedflow', 'id' => self::ACTOR, 'expires' => now()->addHour()->timestamp]]);
        $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
    }

    private function review(string $dataset, string $csv, array $options = [])
    {
        return $this->post(self::URL.'/review', ['dataset' => $dataset, 'file' => UploadedFile::fake()->createWithContent('handoff.csv', $csv)] + $options, ['Accept' => 'application/json']);
    }
}
