<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\Tuki\CardOperations;
use App\Scheduling\Tuki\IntakeJobs;
use App\Scheduling\Tuki\Proposals;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\Request as StorageRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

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

    private function intake(string $name, string $content, ?string $chatId = null, string $caption = ''): array
    {
        if ($chatId === null) {
            $this->postJson($this->base().'/chats', ['id' => $chatId = (string) Str::uuid()])->assertOk();
        }
        $path = $this->base().'/chats/'.$chatId;
        $attachmentId = $this->post($path.'/attachments', [
            'file' => UploadedFile::fake()->createWithContent($name, $content),
        ], ['Accept' => 'application/json'])->assertCreated()->json('attachment.id');
        $jobId = $this->postJson($path.'/messages', ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'text' => $caption, 'attachmentIds' => [$attachmentId]])
            ->assertOk()->json('reply.metadata.intakeJob.id');
        if (config('tuki.storage') === 'supabase') {
            $this->assertDatabaseHas('scheduling.tuki_attachments', ['id' => $attachmentId,
                'expires_at' => now('UTC')->addDays(7)->toDateTimeString()]);
            $this->get($path.'/attachments/'.$attachmentId)->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')->assertContent($content);
            config(['tuki.storage' => 'local']);
            $this->assertFalse(app(IntakeJobs::class)->workOnce());
            config(['tuki.storage' => 'supabase']);
            $this->postJson('/internal/tuki/work')->assertNotFound();
            $headers = $this->workerHeaders('work');
            $this->postJson('/internal/tuki/prune', [], $headers)->assertNotFound();
            $this->postJson('/internal/tuki/work', [], $headers)->assertNoContent();
            $this->postJson('/internal/tuki/work', [], $headers)->assertNotFound();
        } else {
            $this->assertTrue(app(IntakeJobs::class)->workOnce());
        }

        return compact('chatId', 'jobId', 'attachmentId');
    }

    private function workerHeaders(string $task): array
    {
        $timestamp = now()->timestamp;
        $nonce = (string) Str::uuid();

        return ['X-Tuki-Timestamp' => (string) $timestamp, 'X-Tuki-Nonce' => $nonce,
            'X-Tuki-Signature' => hash_hmac('sha256', "$task:$timestamp:$nonce", 'test-worker-token')];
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

    public function test_hosted_worker_prunes_only_its_expired_objects_and_retries_failed_deletes(): void
    {
        config(['tuki.storage' => 'supabase', 'tuki.worker_token' => 'test-worker-token', 'tuki.storage_key' => 'sb_secret_fixture',
            'scheduling.supabase_url' => 'https://storage.example']);
        $chat = (string) Str::uuid();
        $this->postJson($this->base().'/chats', ['id' => $chat])->assertOk();
        $old = now('UTC')->subDays(8);
        $local = (string) Str::uuid();
        $hosted = (string) Str::uuid();
        $orphan = (string) Str::uuid();
        $fresh = (string) Str::uuid();
        DB::statement("attach database ':memory:' as storage");
        DB::statement('create table storage.objects (bucket_id text, name text, created_at text)');
        foreach ([$hosted => $old, $orphan => $old, $fresh => now('UTC')] as $id => $created) {
            DB::table('storage.objects')->insert(['bucket_id' => 'tuki-uploads', 'name' => $id, 'created_at' => $created]);
        }
        foreach ([$local => 'local', $hosted => 'supabase'] as $id => $storage) {
            DB::table('scheduling.tuki_attachments')->insert(['id' => $id, 'chat_id' => $chat, 'owner_id' => self::OWNER,
                'term_id' => self::TERM, 'expires_at' => now('UTC')->subHour(), 'storage_backend' => $storage]);
        }
        $api = 'https://storage.example/storage/v1/object/tuki-uploads';
        Http::preventStrayRequests();
        $available = false;
        Http::fake([$api => function (StorageRequest $request) use (&$available) {
            if (! $available) {
                return Http::response([], 503);
            }
            DB::table('storage.objects')->whereIn('name', $request->data()['prefixes'])->delete();

            return Http::response([]);
        }]);
        $this->postJson('/internal/tuki/prune', [], $this->workerHeaders('prune'))->assertServiceUnavailable();
        $this->assertDatabaseHas('scheduling.tuki_attachments', ['id' => $hosted]);
        $available = true;
        $this->postJson('/internal/tuki/prune', [], $this->workerHeaders('prune'))->assertNoContent();
        $this->assertDatabaseMissing('scheduling.tuki_attachments', ['id' => $hosted]);
        $this->assertDatabaseHas('scheduling.tuki_attachments', ['id' => $local]);
        [$failure, $expired, $orphans] = Http::recorded()->map(fn ($pair) => $pair[0]->data()['prefixes'])->all();
        $this->assertSame([$hosted], $failure);
        $this->assertSame([$hosted], $expired);
        $this->assertSame([$orphan], $orphans);
    }

    private function rehearsalDraft(): array
    {
        DB::table('scheduling.term_faculty')->where('id', 'teacher-a')->update(['name' => 'Ari Demo']);
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher-b', 'name' => 'Bea Demo', 'active' => true, 'cisc' => true]);
        $draft = DB::table('scheduling.drafts')->where('term_id', self::TERM);
        $state = json_decode($draft->value('state'), true);
        $state['entries'] = [];
        $state['cards'][0]['instructor'] = 'Ari Demo';
        $draft->update(['state' => json_encode($state, JSON_THROW_ON_ERROR)]);

        return $state;
    }

    public static function sampleCases(): array
    {
        return [['pdf', 'approve', 'local'], ['txt', 'approve', 'local'], ['txt', 'decline', 'local'],
            ['pdf', 'approve', 'supabase'], ['txt', 'approve', 'supabase']];
    }

    #[DataProvider('sampleCases')]
    public function test_sample_builds_missing_card_and_stages_both_meetings(string $format, string $decision, string $storage): void
    {
        config(['tuki.storage' => $storage, 'tuki.worker_token' => 'test-worker-token', 'tuki.storage_key' => 'sb_secret_fixture',
            'scheduling.supabase_url' => 'https://storage.example']);
        $original = $this->rehearsalDraft();
        $sample = fn ($ext) => file_get_contents(base_path("output/pdf/tuki-timetable/weekly-timetable.$ext"));
        if ($storage === 'supabase') {
            $objects = [];
            $key = Encrypter::generateKey('AES-256-GCM');
            config(['tuki.attachment_key' => base64_encode($key)]);
            Http::preventStrayRequests();
            Http::fake(['https://storage.example/storage/v1/object/*' => function (StorageRequest $request) use (&$objects, $sample, $key) {
                $this->assertTrue($request->hasHeader('apikey', 'sb_secret_fixture'));
                $id = basename($request->url());
                if ($request->method() === 'POST') {
                    $ciphertext = $request->body();
                    $this->assertContains((new Encrypter($key, 'AES-256-GCM'))->decryptString($ciphertext), [$sample('pdf'), $sample('txt')]);
                    $this->assertNotContains($ciphertext, [$sample('pdf'), $sample('txt')]);
                    $objects[$id] = $ciphertext;

                    return Http::response(['Key' => 'tuki-uploads/'.$id]);
                }
                $this->assertStringContainsString('/authenticated/tuki-uploads/', $request->url());

                return Http::response($objects[$id]);
            }]);
        }
        $caption = 'Put this on the timetable and build whatever is missing.';
        $source = $this->intake("weekly.$format", $sample($format), caption: $caption);
        $rows = $this->review($source)->assertOk()->json();
        $this->assertSame(['class_cards' => 1, 'class_placements' => 2], array_count_values(array_column($rows['rows'], 'dataset')));
        $this->assertSame(['ready'], array_values(array_unique(array_column($rows['rows'], 'status'))));
        $apply = ['reviewId' => $rows['reviewId'], 'selected' => array_column($rows['rows'], 'key')];
        $receipt = $this->postJson(self::TRANSFER.'/apply', $apply)->assertOk()->assertJsonPath('staged', true)->json();
        $this->postJson(self::TRANSFER.'/apply', $apply)->assertExactJson($receipt);
        $proposal = app(Proposals::class)->pending(self::OWNER);
        $candidate = Proposals::decode($proposal->candidate);
        $this->assertCount(2, $candidate['cards']);
        $bookings = collect($candidate['entries'])->keyBy('cardId');
        foreach ($candidate['cards'] as $card) {
            $existing = $card['id'] === 'lecture';
            $this->assertSame($existing ? 'IT 95' : 'IT 62', $card['label']);
            $this->assertSame($existing ? 'Ari Demo' : 'Bea Demo', $card['instructor']);
            $slot = $bookings[$card['id']];
            $this->assertSame([$existing ? 0 : 2, 9, 'g1'], [$slot['day'], $slot['start'], $slot['roomId']]);
        }
        $draft = fn () => json_decode(DB::table('scheduling.drafts')->where('term_id', self::TERM)->value('state'), true);
        $this->assertSame($original, $draft());
        $this->postJson(self::PROPOSALS.'/'.$proposal->id.'/decision', ['requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => $decision])->assertOk();
        if ($decision === 'approve') {
            $this->assertEquals($candidate['entries'], $draft()['entries']);
            $other = $format === 'pdf' ? 'txt' : 'pdf';
            $again = $this->intake("same.$other", $sample($other), caption: $caption);
            $this->assertSame(['unchanged', 'unchanged'], array_column($this->review($again)->assertOk()->json('rows'), 'status'));
        } else {
            $this->assertSame($original, $draft());
        }
        $this->assertDatabaseCount('scheduling.releases', 0);
    }

    public function test_card_only_notes_and_summary_then_followup_have_distinct_scopes(): void
    {
        $this->rehearsalDraft();
        $note = 'IT 62 is Technopreneurship. BSIT 3A takes one 180-minute lecture with Bea Demo.';
        $cards = $this->intake('list.txt', $note, caption: "Set up the classes from this list. I'll place them later.");
        $review = $this->review($cards)->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.dataset', 'class_cards')->json();
        $this->assertSame('ready', $review['rows'][0]['status']);

        $source = $this->intake('grid.txt', file_get_contents(base_path('output/pdf/tuki-timetable/weekly-timetable.txt')), caption: 'Just read it and summarize.');
        $this->review($source)->assertUnprocessable();
        $chat = $this->base().'/chats/'.$source['chatId'];
        $this->postJson($chat.'/messages', ['requestId' => $turn = (string) Str::uuid(), 'view' => 'draft',
            'text' => 'Now put those on the timetable and build the missing cards.'])->assertOk()->assertJsonPath('reply.metadata.intakeJob.id', $source['jobId']);
        $this->review($source + ['requestId' => $turn])->assertOk()->assertJsonCount(3, 'rows');
        $this->assertDatabaseCount(Proposals::TABLE, 0);
    }

    public function test_wrong_filename_and_ambiguous_day_request_ask_before_acting(): void
    {
        $this->rehearsalDraft();
        $source = $this->intake('actual.txt', self::NOTES, caption: 'Just read this.');
        $url = $this->base().'/chats/'.$source['chatId'].'/messages';
        $this->postJson($url, ['requestId' => (string) Str::uuid(), 'view' => 'draft',
            'text' => 'Use other.txt to build the missing cards.'])->assertOk()->assertSee('actual.txt')
            ->assertJsonMissingPath('reply.metadata.intakeJob.attachmentId');
        $this->postJson($url, ['requestId' => (string) Str::uuid(), 'view' => 'draft', 'selection' => 'lecture',
            'editorRevision' => 9, 'text' => 'Take this one off Tuesday.'])->assertOk()->assertSee('unplaced');
        $this->assertDatabaseCount(Proposals::TABLE, 0);
    }

    public function test_plain_sentence_places_a_class_and_deselected_dependency_cannot_be_staged(): void
    {
        $this->rehearsalDraft();
        $source = $this->intake('ordinary.txt', 'Bea Demo teaches Technopreneurship to BSIT 3A on Wednesdays, nine to noon in CISC Room 3.', caption: 'Build missing cards and schedule the classes.');
        $review = $this->review($source)->assertOk()->assertJsonCount(2, 'rows')->json();
        foreach ($review['rows'] as $row) {
            $this->assertSame('ready', $row['status'], $row['message']);
            $this->postJson(self::TRANSFER.'/apply', ['reviewId' => $review['reviewId'], 'selected' => [$row['key']]])->assertUnprocessable();
        }
        $this->assertDatabaseCount(Proposals::TABLE, 0);
    }

    public function test_venue_and_split_requests_work_without_a_command_template(): void
    {
        $this->rehearsalDraft();
        $chat = (string) Str::uuid();
        $this->postJson($this->base().'/chats', ['id' => $chat])->assertOk();
        foreach ([
            'Can you split this lecture into two 90-minute meetings?' => ['parts', [90, 90]],
            'Make CISC Room 2 the venue for this card.' => ['roomId', 'g2'],
            'Assign Bea to IT 95 for BSIT 3A.' => ['instructor', 'Bea Demo'],
            'Let Bea take this class instead.' => ['instructor', 'Bea Demo'],
            'I’d like Bea to teach this one.' => ['instructor', 'Bea Demo'],
            'Can we switch the instructor on this card to Bea?' => ['instructor', 'Bea Demo'],
        ] as $text => [$field, $value]) {
            $answer = $this->postJson($this->base()."/chats/$chat/messages", ['text' => $text, 'view' => 'draft', 'requestId' => (string) Str::uuid(), 'selection' => 'lecture', 'editorRevision' => 9])->assertOk();
            $pending = app(Proposals::class)->pending(self::OWNER);
            $this->assertNotNull($pending, $answer->json('reply.content'));
            $this->assertSame($value, Proposals::decode($pending->candidate)['cards'][0][$field]);
            $this->postJson(self::PROPOSALS.'/'.$pending->id.'/decision', ['requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'decline'])->assertOk();
        }
    }

    public function test_lecture_change_checks_the_protected_lab_and_ambiguous_instructor(): void
    {
        $state = $this->rehearsalDraft();
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $state = app(CardOperations::class)->apply($term, $state, 'build_class',
            ['id' => 'architecture', 'subjectId' => 'curriculum:it51', 'sectionId' => 'bsit2a', 'facultyId' => 'teacher-a',
                'labs' => [['id' => 'architecture-lab', 'subjectId' => 'curriculum:it51a', 'facultyId' => 'teacher-a']]]);
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($state)]);
        $chat = (string) Str::uuid();
        $this->postJson($this->base().'/chats', ['id' => $chat])->assertOk();
        $say = fn ($words) => $this->postJson($this->base()."/chats/$chat/messages", ['requestId' => (string) Str::uuid(),
            'view' => 'draft', 'selection' => 'architecture', 'editorRevision' => 9, 'text' => $words])->assertOk();
        $say('Si Bea na ang magtuturo dito. Lab stays with Bea.')->assertSee('current lab assignment');
        $this->assertNull(app(Proposals::class)->pending(self::OWNER));
        $say('Si Bea na ang magtuturo dito. Lab stays with Ari.');
        $pending = app(Proposals::class)->pending(self::OWNER);
        $this->assertNotNull($pending);
        $candidate = collect(Proposals::decode($pending->candidate)['cards'])->keyBy('id');
        $this->assertSame('Bea Demo', $candidate['architecture']['instructor']);
        $this->assertSame(collect($state['cards'])->firstWhere('id', 'architecture-lab'), $candidate['architecture-lab']);
        $this->postJson(self::PROPOSALS.'/'.$pending->id.'/decision', ['requestId' => (string) Str::uuid(), 'version' => 1, 'decision' => 'decline'])->assertOk();
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher-c', 'name' => 'Bea Cruz', 'active' => true, 'cisc' => true]);
        $say('Let Bea take this lecture.')->assertSee('Bea Cruz')->assertSee('Bea Demo');
        $this->assertNull(app(Proposals::class)->pending(self::OWNER));
    }

    public function test_file_purposes_respect_negation_and_block_uncertain_builds(): void
    {
        $this->rehearsalDraft();
        $sample = file_get_contents(base_path('output/pdf/tuki-timetable/weekly-timetable.txt'));
        $cards = $this->intake('cards.txt', $sample, caption: 'Only build the missing cards.');
        $rows = $this->review($cards)->assertOk()->json('rows');
        $this->assertSame(['class_cards'], array_values(array_unique(array_column($rows, 'dataset'))));
        $source = $this->intake('unresolved.txt', str_replace('Bea Demo', 'Unknown Demo', $sample), caption: 'Prepare placements and build the missing cards.');
        $rows = $this->review($source)->assertOk()->json('rows');
        $this->assertSame(2, count(array_filter($rows, fn ($row) => $row['status'] === 'blocked')));
        $this->assertDatabaseCount(Proposals::TABLE, 0);
    }

    public function test_a_short_file_followup_and_conflicting_existing_duration(): void
    {
        $this->rehearsalDraft();
        $sample = file_get_contents(base_path('output/pdf/tuki-timetable/weekly-timetable.txt'));
        $source = $this->intake('weekly.txt', str_replace('one 180-minute lecture with Ari', 'one 120-minute lecture with Ari', $sample));
        $url = $this->base().'/chats/'.$source['chatId'].'/messages';
        $this->postJson($url, ['requestId' => $turn = (string) Str::uuid(), 'view' => 'draft', 'text' => 'Cards and placements, please.'])
            ->assertOk()->assertJsonPath('reply.metadata.intakeJob.purpose', 'build-and-place');
        $rows = $this->review($source + ['requestId' => $turn])->assertOk()->json('rows');
        $blocked = array_values(array_filter($rows, fn ($row) => $row['status'] === 'blocked'));
        $this->assertCount(1, $blocked);
        $this->assertStringContainsString('duration', $blocked[0]['message']);
        $this->assertDatabaseCount(Proposals::TABLE, 0);
    }

    public function test_mismatched_semester_or_subject_title_cannot_create_a_card(): void
    {
        $this->rehearsalDraft();
        $sample = file_get_contents(base_path('output/pdf/tuki-timetable/weekly-timetable.txt'));
        $caption = 'Schedule these and build the missing cards.';
        $wrongTerm = $this->intake('wrong-term.txt', str_replace('First semester', 'Second semester', $sample), caption: $caption);
        $this->review($wrongTerm)->assertUnprocessable();
        $badTitle = $this->intake('mismatched.txt', str_replace('IT 62 is Technopreneurship', 'IT 62 is Research Methods for IT', $sample), caption: $caption);
        $rows = $this->review($badTitle)->assertOk()->json('rows');
        $this->assertSame(2, count(array_filter($rows, fn ($row) => $row['status'] === 'blocked')));
    }

    public function test_occupied_slot_blocks_its_derived_card_and_leaves_other_meeting_available(): void
    {
        $state = $this->rehearsalDraft();
        $state['entries'][] = ['id' => 'busy', 'cardId' => 'lecture', 'part' => 0, 'roomId' => 'g1', 'day' => 2, 'start' => 9, 'end' => 12, 'mode' => 'schedule'];
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->update(['state' => json_encode($state)]);
        $sample = preg_replace('/^IT 95 \|.*$/m', '', file_get_contents(base_path('output/pdf/tuki-timetable/weekly-timetable.txt')));
        $source = $this->intake('busy.txt', $sample, caption: 'Schedule these and build the missing cards.');
        $review = $this->review($source)->assertOk()->json();
        $this->assertSame(['blocked', 'blocked'], array_column($review['rows'], 'status'));
        $this->assertDatabaseCount(Proposals::TABLE, 0);
    }

    public static function cardPhrasings(): array
    {
        return json_decode(file_get_contents(__DIR__.'/../../Fixtures/TukiLanguage/companion-holdout.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    #[DataProvider('cardPhrasings')]
    public function test_paraphrased_card_request_preserves_untouched_fields(string $language, string $text, string $expected): void
    {
        $original = $this->rehearsalDraft();
        $chat = (string) Str::uuid();
        $this->postJson($this->base().'/chats', ['id' => $chat])->assertOk();
        $answer = $this->postJson($this->base()."/chats/$chat/messages", ['text' => $text, 'view' => 'draft', 'requestId' => (string) Str::uuid(), 'selection' => 'lecture', 'editorRevision' => 9])->assertOk();
        $pending = app(Proposals::class)->pending(self::OWNER);
        if ($expected === 'edit') {
            $this->assertNotNull($pending, $answer->json('reply.content'));
            $candidate = Proposals::decode($pending->candidate);
            $this->assertSame('Bea Demo', $candidate['cards'][0]['instructor']);
            $this->assertSame($original['entries'], $candidate['entries']);
            $this->assertSame('lecture', $candidate['cards'][0]['id']);
        } else {
            $this->assertNull($pending);
            if ($expected === 'clarify') {
                $answer->assertJsonPath('reply.metadata.interpretation.reason', 'clarify');
            } else {
                $answer->assertSee($language === 'fil' ? 'Ari Demo' : 'Bea Demo');
            }
        }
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
