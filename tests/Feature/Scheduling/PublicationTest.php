<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassCatalog;
use App\Scheduling\TransferFiles;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicationTest extends TestCase
{
    private const TERM = 'a6731091-5853-44f0-95dc-ad570dae3eb1';

    private const REGISTRAR = 'a6731091-5853-44f0-95dc-ad570dae3eb2';

    private string $termUrl = '/schedules/terms/'.self::TERM;

    protected function setUp(): void
    {
        parent::setUp();

        config(['scheduling.enabled' => true, 'scheduling.registrar_id' => self::REGISTRAR]);
        $this->travelTo(now('Asia/Manila')->setDate(2026, 11, 30));
        DB::connection()->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock', fn ($id) => null, 1);
        DB::statement("attach database ':memory:' as scheduling");
        DB::statement('create table scheduling.terms (id text primary key, academic_year_start integer, semester integer, starts_on text, ends_on text, early_close_on text, finalized_at text, calendar_confirmed integer, revision integer)');
        DB::statement('create table scheduling.releases (id text primary key, term_id text, working_revision integer, published_at text, published_by text, entries text, draft_checkpoint text, unique (term_id, working_revision))');
        DB::statement('create table scheduling.drafts (term_id text primary key, state text, updated_at text, updated_by text)');
        DB::statement('create table scheduling.term_faculty (term_id text, id text, name text, cisc integer, active integer)');
        DB::statement('create table scheduling.term_non_teaching_dates (term_id text, date text)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        DB::table('scheduling.terms')->insert([
            'id' => self::TERM, 'academic_year_start' => 2026, 'semester' => 1, 'starts_on' => '2026-08-01',
            'ends_on' => '2026-12-31', 'early_close_on' => '2026-12-01', 'calendar_confirmed' => true, 'revision' => 4,
        ]);
        DB::table('scheduling.term_faculty')->insert([
            'term_id' => self::TERM, 'id' => 'teacher', 'name' => 'Fixture Instructor', 'active' => true, 'cisc' => false,
        ]);
    }

    public function test_transfer_timetable_limits_guest_print_to_one_published_resource_and_pins_downloads(): void
    {
        $this->storeTransferFixture();
        $url = $this->termUrl.'/transfer/timetable?scope=venue&keys[]=g3';
        $this->getJson($url)->assertOk()->assertJsonPath('entryCount', 1)
            ->assertJsonPath('groups.0.entries.0.start', 9)
            ->assertJsonMissingPath('groups.0.entries.0.instructor')->assertJsonPath('options.faculty', []);
        $this->getJson($url.'&source=draft')->assertForbidden();
        $this->getJson($url.'&keys[]=g2')->assertForbidden();
        $this->getJson($url.'&format=xlsx')->assertForbidden();
        $this->getJson($this->termUrl.'/transfer/timetable?scope=faculty')->assertForbidden();
        $this->getJson($url.'&version=obsolete')->assertConflict();
        $this->getJson($url.'&mode=exam&week=2026-11-23')->assertOk()->assertJsonPath('entryCount', 0);
        $this->getJson($url.'&mode=exam&week=2027-05-24')->assertUnprocessable();
        DB::table('scheduling.releases')->where('id', self::TERM)->update(['draft_checkpoint' => json_encode([
            'calendar' => ['startsOn' => '2026-08-10', 'endsOn' => '2026-12-18', 'nonTeachingDates' => []],
        ])]);
        $this->getJson($url)->assertOk()->assertJsonPath('term.startsOn', '2026-08-10')->assertJsonPath('term.endsOn', '2026-12-18');
        $this->getJson($url.'&mode=exam&week=2026-12-21')->assertUnprocessable();
        $this->signIn();
        $this->getJson($url.'&source=draft')->assertOk()->assertJsonPath('version', '4')
            ->assertJsonPath('groups.0.entries.0.start', 10);
        $this->getJson($url)->assertOk()->assertJsonPath('groups.0.entries.0.start', 9);
    }

    public function test_transfer_print_uses_published_faculty_identity_and_counts_dual_roles_once(): void
    {
        $this->storeTransferFixture();
        config(['scheduling.faculty_enabled' => true]);
        DB::statement('create table scheduling.faculty_accounts (auth_id text, faculty_id text)');
        DB::table('scheduling.faculty_accounts')->insert(['auth_id' => self::REGISTRAR, 'faculty_id' => 'viewer']);
        DB::statement('alter table scheduling.releases add column faculty_meetings text');
        $member = ['id' => 'teacher', 'name' => 'Released Faculty'];
        DB::table('scheduling.releases')->update(['faculty_meetings' => json_encode([
            'exam-meeting' => ['instructor' => $member, 'proctor' => $member],
        ])]);
        $this->withSession(['schedule_faculty' => ['id' => self::REGISTRAR, 'expires' => now()->addHour()->timestamp]]);
        $url = $this->termUrl.'/transfer/timetable?scope=faculty&keys[]=teacher&mode=exam&week=2026-11-30';
        $this->getJson($url)->assertOk()->assertJsonPath('entryCount', 1)
            ->assertJsonPath('groups.0.entries.0.proctor', 'Released Faculty');
        $this->getJson($url.'&format=ics')->assertForbidden();
    }

    public function test_registrar_downloads_selected_revision_using_real_file_writers(): void
    {
        $this->storeTransferFixture();
        $this->signIn();
        $url = $this->termUrl.'/transfer/timetable?scope=section&keys[]=BSIT%201A&mode=all&version='.self::TERM;
        $csv = $this->get($url.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Understanding the Self', $csv);
        $this->assertStringContainsString('09:00', $csv);
        $book = $this->get($url.'&format=xlsx')->assertOk()->baseResponse;
        $path = $book->getFile()->getPathname();
        try {
            $sheets = (new TransferFiles)->readTables(new UploadedFile($path, 'example.xlsx', null, null, true));
            $this->assertArrayHasKey('Class Schedule', $sheets);
            $this->assertArrayHasKey('Reserved Schedule', $sheets);
        } finally {
            unlink($path);
        }
        $calendar = $this->get($url.'&format=ics')->assertOk()->streamedContent();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $calendar);
        $this->assertSame(2, substr_count($calendar, 'BEGIN:VEVENT'));
        $this->assertStringContainsString('RRULE:FREQ=WEEKLY;', $calendar);
    }

    private function storeTransferFixture(): void
    {
        $draft = $this->draft();
        DB::table('scheduling.releases')->insert(['term_id' => self::TERM, 'id' => self::TERM, 'working_revision' => 3,
            'entries' => json_encode($draft['entries']), 'published_at' => '2026-11-24 12:00:00']);
        $draft['entries'][0]['start'] = 10;
        $draft['entries'][0]['end'] = 13;
        DB::table('scheduling.drafts')->insert(['term_id' => self::TERM, 'state' => json_encode($draft)]);
    }

    public function test_pending_timetable_and_editable_exports_are_separate_from_the_saved_draft_and_release(): void
    {
        $this->storeTransferFixture();
        $saved = DB::table('scheduling.drafts')->value('state');
        $candidate = json_decode($saved, true);
        $candidate['entries'][0]['start'] = 11;
        $candidate['entries'][0]['end'] = 14;
        $proposal = 'a6731091-5853-44f0-95dc-ad570dae3eb3';
        DB::statement('create table scheduling.tuki_proposals (id text, owner_id text, term_id text, version integer, base_revision integer, status text, candidate text)');
        DB::table('scheduling.tuki_proposals')->insert(['id' => $proposal, 'owner_id' => self::REGISTRAR, 'term_id' => self::TERM,
            'version' => 2, 'base_revision' => 4, 'status' => 'pending', 'candidate' => json_encode($candidate)]);
        $timetable = $this->termUrl.'/transfer/timetable?scope=venue&keys[]=g3';
        $data = $this->termUrl.'/transfer/data?datasets[]=class_placements';
        $this->getJson($timetable.'&source=pending')->assertForbidden();
        $this->getJson($data.'&format=summary&source=pending')->assertUnauthorized();
        $this->signIn();
        $token = "proposal-$proposal-v2";
        foreach (['published' => 9, 'draft' => 10, 'pending' => 11] as $source => $start) {
            $endpoint = $timetable."&source=$source";
            $version = $this->getJson($endpoint)->assertOk()->assertJsonPath('groups.0.entries.0.start', $start)->json('version');
            $csv = $this->get($endpoint."&format=csv&version=$version")->assertOk()->streamedContent();
            $this->assertStringContainsString(sprintf('%02d:00', $start), $csv);
        }
        $this->getJson($timetable.'&source=pending')->assertOk()->assertJsonPath('version', $token)->assertJsonPath('proposalVersion', 2);
        $this->getJson($timetable.'&source=pending&format=csv&version=4')->assertConflict();
        $this->getJson($data.'&format=summary&source=pending')->assertOk()->assertJsonPath('version', $token);
        $this->getJson($data.'&format=csv&source=pending&version=4')->assertConflict();
        $editable = $this->get($data.'&format=csv&source=pending&version='.$token)->assertOk()->streamedContent();
        $this->assertStringContainsString('11:00', $editable);
        $this->assertStringContainsString('Pending Tuki review', $editable);
        $pendingCalendar = $this->get($timetable.'&source=pending&format=ics&version='.$token)->assertOk()->streamedContent();
        $publishedCalendar = $this->get($timetable.'&source=published&format=ics')->assertOk()->streamedContent();
        $this->assertStringContainsString('X-WR-CALNAME:Pending Tuki review', $pendingCalendar);
        $this->assertNotSame(str($publishedCalendar)->after('UID:')->before("\r\n")->value(),
            str($pendingCalendar)->after('UID:')->before("\r\n")->value());
        $this->getJson($this->termUrl.'/release?source=pending')->assertOk()->assertJsonPath('changes.0.before.start', 9)
            ->assertJsonPath('changes.0.after.start', 11)->assertJsonPath('canClearEdits', false);
        $this->getJson($this->termUrl.'/release')->assertOk()->assertJsonPath('changes.0.after.start', 10)->assertJsonPath('canClearEdits', false);
        $this->postJson($this->termUrl.'/release', ['expectedRevision' => 4])->assertConflict();

        DB::table('scheduling.tuki_proposals')->where('id', $proposal)->update(['version' => 3]);
        $this->getJson($timetable.'&source=pending&format=csv&version='.$token)->assertConflict();
        $this->getJson($data.'&source=pending&format=csv&version='.$token)->assertConflict();

        DB::table('scheduling.tuki_proposals')->where('id', $proposal)->update(['owner_id' => $proposal]);
        $this->getJson($timetable.'&source=pending')->assertNotFound();
        $this->getJson($data.'&source=pending&format=summary')->assertNotFound();
        $this->getJson($this->termUrl.'/release?source=pending')->assertNotFound();
        $this->assertSame($saved, DB::table('scheduling.drafts')->value('state'));
        $this->assertDatabaseCount('scheduling.releases', 1);
    }

    public function test_dated_assessments_use_the_calendar_day_and_selected_version_bounds_in_every_timetable_format(): void
    {
        $this->storeTransferFixture();
        $draft = $this->draft();
        $exam = array_replace($draft['entries'][1], ['day' => 6, 'date' => '2026-12-01']);
        unset($exam['roomLabel']);
        $draft['entries'] = [$draft['entries'][0], $exam,
            array_replace($exam, ['id' => 'later', 'date' => '2026-12-02']),
            array_replace($exam, ['id' => 'invalid', 'date' => '2026-11-31']),
        ];
        $this->storeDraft($draft);
        DB::table('scheduling.releases')->where('id', self::TERM)->update([
            'entries' => json_encode($draft['entries']),
            'draft_checkpoint' => json_encode(['calendar' => ['startsOn' => '2026-08-01', 'endsOn' => '2026-12-01']]),
        ]);
        $url = $this->termUrl.'/transfer/timetable?scope=venue&keys[]=g3&mode=exam&week=2026-11-30';
        $this->getJson($url)->assertOk()->assertJsonPath('entryCount', 1)
            ->assertJsonPath('groups.0.label', 'CISC Room 1')
            ->assertJsonPath('groups.0.entries.0.date', '2026-12-01')->assertJsonPath('groups.0.entries.0.day', 1);
        $this->signIn();
        $this->getJson($url.'&source=draft')->assertOk()->assertJsonPath('entryCount', 2)
            ->assertJsonPath('groups.0.entries.0.day', 1)->assertJsonPath('groups.0.entries.1.day', 2);
        $csv = $this->get($url.'&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Tuesday,2026-12-01,13:00,14:00', $csv);
        $file = $this->get($url.'&format=xlsx')->assertOk()->baseResponse->getFile()->getPathname();
        try {
            $sheets = (new TransferFiles)->readTables(new UploadedFile($file, 'exam.xlsx', null, null, true));
            $this->assertSame(['Tuesday'], array_column($sheets['Reserved Schedule']['rows'], 'Weekday'));
            $this->assertSame(['2026-12-01'], array_column($sheets['Reserved Schedule']['rows'], 'Date'));
            $this->assertSame(['CISC Room 1'], array_column($sheets['Reserved Schedule']['rows'], 'Room or venue'));
        } finally {
            unlink($file);
        }
        $ics = $this->get($url.'&format=ics')->assertOk()->streamedContent();
        $this->assertSame(1, substr_count($ics, 'BEGIN:VEVENT'));
        $this->assertStringContainsString('DTSTART:20261201T050000Z', $ics);
        $this->assertStringContainsString('LOCATION:CISC Room 1', $ics);
    }

    public function test_standard_cards_are_private_term_drafts_and_removals_persist(): void
    {
        config(['scheduling.standard_cards' => true]);
        DB::table('scheduling.term_faculty')->where('term_id', self::TERM)->update(['cisc' => true]);
        $this->signIn();
        $snapshot = $this->getJson($this->termUrl.'/editor')->assertOk()->json();
        $cards = collect($snapshot['cards']);
        $lecture = $cards->firstWhere(fn ($card) => $card['label'] === 'IT51' && $card['section'] === 'BSIT 2A');
        $external = $cards->firstWhere(fn ($card) => $card['label'] === 'GEC 11' && $card['section'] === 'BSIT 1A');
        $this->assertTrue($lecture['standardTemplate']);
        $this->assertSame('', $lecture['instructor']);
        $this->assertSame(['curriculum:it51a'], $lecture['requiredLabComponentIds']);
        $lab = $cards->firstWhere(fn ($card) => ($card['lab']['lectureId'] ?? '') === $lecture['id']);
        $this->assertSame('IT51A', $lab['label'] ?? null);
        $this->assertSame([180], $lab['parts']);
        $this->assertSame('BSIT 2A', $lab['section']);
        $this->assertTrue($lab['standardTemplate']);
        $this->assertSame('', $lab['instructor']);
        $this->assertTrue($external['externalSubject']);
        $this->assertArrayNotHasKey('externalVenue', $external);
        $this->assertTrue($cards->contains(fn ($card) => $card['label'] === 'ESC33' && $card['section'] === 'BSEE 2A'));
        $this->assertFalse($cards->contains(fn ($card) => $card['section'] === 'BSEE 2B' || $card['label'] === 'IT 52'));
        $bsee = array_values(array_filter($snapshot['catalog']['sections'], fn ($section) => $section['programs'] === ['BSEE']));
        $this->assertSame(['bsee2a'], array_column($bsee, 'id'));
        $this->assertNull($bsee[0]['students']);
        $this->getJson($this->termUrl.'/weekly')->assertJsonCount(0, 'entries');
        $this->getJson($this->termUrl.'/release')->assertJsonPath('unplacedCards', 0);
        $missingFaculty = $snapshot['cards'];
        foreach ($missingFaculty as &$card) {
            if ($card['id'] === $lecture['id']) {
                $card['instructor'] = 'Fixture Instructor';
            }
        }
        unset($card);
        $this->postJson($this->termUrl.'/commands', ['expectedRevision' => $snapshot['revision'], 'action' => 'schedule',
            'input' => ['cards' => $missingFaculty, 'entries' => []]])->assertUnprocessable()
            ->assertJsonPath('message', 'Assign an instructor to every lab before completing the class.');
        $releaseId = $this->postJson($this->termUrl.'/release', ['expectedRevision' => $snapshot['revision']])->assertCreated()->json('releaseId');

        $this->postJson($this->termUrl.'/commands', ['expectedRevision' => $snapshot['revision'], 'action' => 'schedule', 'input' => [
            'cards' => $snapshot['cards'], 'entries' => [['id' => 'attempt', 'cardId' => $external['id'], 'part' => 0,
                'roomId' => 'g1', 'day' => 0, 'start' => 8]],
        ]])->assertUnprocessable()->assertJsonPath('message', 'Assign faculty before placing a standard class card.');

        $retained = $cards->reject(fn ($card) => $card['id'] === $external['id'])->values()->all();
        $revision = $this->postJson($this->termUrl.'/commands', ['expectedRevision' => $snapshot['revision'], 'action' => 'schedule',
            'input' => ['cards' => $retained, 'entries' => []]])->assertOk()->json('revision');
        $this->getJson($this->termUrl.'/editor')->assertOk()->assertJsonPath('revision', $revision)->assertJsonPath('cards', $retained);
        $this->getJson($this->termUrl.'/release')->assertJsonPath('hasScheduleEdits', false);
        $this->postJson($this->termUrl.'/commands', ['expectedRevision' => $revision, 'action' => 'clear-unpublished',
            'input' => ['publishedReleaseId' => $releaseId]])->assertOk()->assertJsonPath('cards', $retained);

        $current = $this->getJson($this->termUrl.'/editor')->assertOk()->json();
        $assigned = $current['cards'];
        foreach ($assigned as &$card) {
            if (in_array($card['id'], [$lecture['id'], $lab['id']], true)) {
                $card['instructor'] = 'Fixture Instructor';
            }
        }
        unset($card);
        $completed = $this->postJson($this->termUrl.'/commands', ['expectedRevision' => $current['revision'], 'action' => 'schedule',
            'input' => ['cards' => $assigned, 'entries' => []]])->assertOk()->json('cards');
        $completedGroup = collect($completed)->whereIn('id', [$lecture['id'], $lab['id']])->keyBy('id');
        $this->assertSame(['Fixture Instructor', 'Fixture Instructor'], $completedGroup->pluck('instructor')->all());
        $this->assertFalse($completedGroup->contains(fn ($card) => $card['standardTemplate'] ?? false));
        $this->assertSame($lecture['id'], $completedGroup[$lab['id']]['lab']['lectureId']);
    }

    public function test_a_year_only_laboratory_course_can_create_templates_in_either_regular_semester(): void
    {
        config(['scheduling.standard_cards' => true]);
        $secondYear = config('scheduling-standard.1.BSIT.2');
        config(['scheduling-standard.1.BSIT.2' => array_values(array_diff($secondYear, ['it53']))]);
        $this->signIn();
        $state = $this->getJson($this->termUrl.'/editor')->assertOk()->json();
        $this->assertSame(['BSIT 2A', 'BSIT 2B', 'BSIT 2C'], array_column(array_filter($state['cards'], fn ($card) => $card['label'] === 'IT53A'), 'section'));

        DB::table('scheduling.terms')->where('id', self::TERM)->update(['semester' => 2]);
        DB::table('scheduling.drafts')->where('term_id', self::TERM)->delete();
        $state = $this->getJson($this->termUrl.'/editor')->assertOk()->json();
        $this->assertSame(['BSIT 2A', 'BSIT 2B', 'BSIT 2C'], array_column(array_filter($state['cards'], fn ($card) => $card['label'] === 'IT53A'), 'section'));
        $this->assertFalse(collect($state['cards'])->contains(fn ($card) => $card['label'] === 'IT51A'));
    }

    public function test_existing_standard_cards_get_missing_labs_without_recreating_removed_lectures(): void
    {
        config(['scheduling.standard_cards' => true]);
        $this->signIn();
        $first = $this->getJson($this->termUrl.'/editor')->assertOk()->json();
        $stored = json_decode(DB::table('scheduling.drafts')->where('term_id', $first['term']['id'])->value('state'), true);
        $stored['standardCardsProvisioned'] = true;
        $stored['cards'] = array_values(array_filter($stored['cards'], fn ($card) => empty($card['lab']) && $card['label'] !== 'IT51'));
        $this->storeDraft($stored);

        $next = $this->getJson($this->termUrl.'/editor')->assertOk()->json();
        $cards = collect($next['cards']);
        $lecture = $cards->firstWhere(fn ($card) => $card['label'] === 'IT53' && $card['section'] === 'BSIT 2B');
        $this->assertTrue($cards->contains(fn ($card) => ($card['lab']['lectureId'] ?? '') === $lecture['id'] && $card['label'] === 'IT53A'));
        $this->assertFalse($cards->contains(fn ($card) => in_array($card['label'], ['IT51', 'IT51A'])));
        $this->getJson($this->termUrl.'/editor')->assertOk()->assertJsonPath('revision', $next['revision'])->assertJsonPath('cards', $next['cards']);
    }

    public function test_standard_card_can_be_completed_as_an_internal_class(): void
    {
        config(['scheduling.standard_cards' => true]);
        $this->signIn();
        $snapshot = $this->getJson($this->termUrl.'/editor')->assertOk()->json();
        $cards = $snapshot['cards'];
        $index = collect($cards)->search(fn ($card) => $card['label'] === 'GEC 11' && $card['section'] === 'BSIT 1A');
        $cards[$index]['instructor'] = 'Fixture Instructor';
        $command = $this->termUrl.'/commands';
        $updated = $this->postJson($command, ['expectedRevision' => $snapshot['revision'], 'action' => 'schedule', 'input' => [
            'cards' => $cards, 'entries' => [['id' => 'class-meeting', 'cardId' => $cards[$index]['id'], 'part' => 0,
                'roomId' => 'g1', 'day' => 0, 'start' => 8]],
        ]])->assertOk();
        $updated->assertJsonMissingPath("cards.$index.standardTemplate")
            ->assertJsonPath('entries.0.roomId', 'g1')
            ->assertJsonPath('entries.0.externalSubject', true);
        $this->getJson($this->termUrl.'/weekly')->assertJsonCount(0, 'entries');
    }

    public function test_standard_cards_follow_the_semester_and_leave_midyear_empty(): void
    {
        config(['scheduling.standard_cards' => true]);
        $this->signIn();
        foreach ([2, 3] as $semester) {
            $term = 'a6731091-5853-44f0-95dc-ad570dae3eb'.($semester + 1);
            DB::table('scheduling.terms')->insert([
                'id' => $term, 'academic_year_start' => 2027, 'semester' => $semester, 'starts_on' => '2028-01-01',
                'ends_on' => '2028-07-31', 'early_close_on' => '2028-07-01', 'calendar_confirmed' => false, 'revision' => 0,
            ]);
            $snapshot = $this->getJson('/schedules/terms/'.$term.'/editor')->assertOk()->json();
            if ($semester === 3) {
                $this->assertSame([], $snapshot['cards']);
                $this->assertSame(0, $snapshot['revision']);

                continue;
            }
            $cards = collect($snapshot['cards']);
            $this->assertTrue($cards->contains(fn ($card) => $card['label'] === 'IT 52' && $card['section'] === 'BSIT 2A'));
            $this->assertFalse($cards->contains(fn ($card) => $card['label'] === 'IT51'));
            $this->assertTrue($cards->contains(fn ($card) => $card['label'] === 'GEE 22' && $card['section'] === 'BSMA 1A'
                && $card['requiredLabComponentIds'] === ['service:gee22a']));
            $sections = collect($snapshot['catalog']['sections'])->keyBy('id');
            $this->assertContains('service:gee13', $sections['abphilo1a']['subjectIds']);
            $this->assertContains('service:gee13', $sections['abphilo2a']['subjectIds']);
            $this->assertFalse($cards->contains(fn ($card) => str_starts_with($card['section'], 'ABPHILO')));
        }
    }

    public function test_registrar_can_approve_exact_revision_and_live_editor_saves_stay_private_until_approved(): void
    {
        $draft = $this->draft();
        $this->storeDraft($draft);
        $release = $this->termUrl.'/release';
        $weekly = $this->termUrl.'/weekly';

        $this->getJson($release)->assertUnauthorized();
        $this->postJson($release, ['expectedRevision' => 4])->assertUnauthorized();
        $this->signIn('faculty1@cisc.schedflow');
        $this->postJson($release, ['expectedRevision' => 4])->assertUnauthorized();

        $this->signIn();
        $this->getJson($release)->assertOk()->assertJsonPath('revision', 4)->assertJsonCount(2, 'entries')
            ->assertJsonPath('unplacedCards', 1)->assertJsonPath('blockers', []);
        $this->getJson($weekly)->assertJsonPath('releaseId', null);
        $first = $this->postJson($release, ['expectedRevision' => 4])->assertCreated()->json('releaseId');
        $this->postJson($release, ['expectedRevision' => 4])->assertOk()->assertJsonPath('releaseId', $first);
        $this->assertDatabaseCount('scheduling.releases', 1);
        $this->assertDatabaseHas('scheduling.releases', ['id' => $first, 'published_by' => self::REGISTRAR]);
        $this->getJson($weekly)->assertJsonPath('entries.0.start', 9)->assertJsonMissingPath('entries.0.instructor');
        $this->getJson($weekly.'?mode=exam&week=2026-11-30')->assertJsonPath('entries.0.subject', 'Understanding the Self quiz')
            ->assertJsonMissingPath('entries.0.proctor');

        $draft['entries'][0]['start'] = 10;
        $this->postJson($this->termUrl.'/commands', ['expectedRevision' => 4, 'action' => 'schedule', 'input' => [
            'cards' => $draft['cards'], 'entries' => $draft['entries'],
        ]])->assertOk()->assertJsonPath('revision', 5)->assertJsonPath('entries.0.start', 10);
        $this->getJson($this->termUrl.'/editor')->assertJsonPath('entries.0.start', 10);
        $this->postJson($release, ['expectedRevision' => 4])->assertConflict();
        $this->getJson($weekly)->assertJsonPath('releaseId', $first)->assertJsonPath('entries.0.start', 9);

        DB::statement("create trigger scheduling.reject_release before insert on releases begin select raise(abort, 'Release write failed'); end");
        $this->postJson($release, ['expectedRevision' => 5])->assertInternalServerError();
        $this->assertDatabaseCount('scheduling.releases', 1);
        $this->getJson($weekly)->assertJsonPath('releaseId', $first);
        DB::statement('drop trigger scheduling.reject_release');

        $this->postJson($release, ['expectedRevision' => 5])->assertCreated();
        $this->getJson($weekly)->assertJsonPath('entries.0.start', 10);
    }

    public function test_editor_retries_an_inconsistent_read_and_rejects_a_second_change(): void
    {
        $this->signIn();
        $remainingChanges = 1;
        DB::listen(function (QueryExecuted $query) use (&$remainingChanges) {
            if ($remainingChanges > 0 && str_contains($query->sql, 'term_non_teaching_dates')) {
                $remainingChanges--;
                DB::table('scheduling.terms')->where('id', self::TERM)->increment('revision');
            }
        });
        $this->getJson($this->termUrl.'/editor')->assertOk()->assertJsonPath('revision', 5);

        $remainingChanges = 2;
        $this->getJson($this->termUrl.'/editor')->assertServiceUnavailable();
    }

    public function test_failed_review_preserves_previous_release_and_closed_revision_can_be_approved(): void
    {
        $draft = $this->draft();
        $this->storeDraft($draft);
        $this->signIn();
        $release = $this->termUrl.'/release';
        DB::table('scheduling.terms')->update(['finalized_at' => now()]);
        $first = $this->postJson($release, ['expectedRevision' => 4])->assertCreated()->json('releaseId');

        DB::table('scheduling.terms')->update(['revision' => 5]);
        DB::table('scheduling.term_faculty')->update(['active' => false]);
        $draft['cards'][0]['parts'] = [90, 90];
        $draft['entries'][0]['end'] = 10.5;
        $this->storeDraft($draft);
        $this->getJson($release)->assertJsonCount(2, 'blockers')
            ->assertJsonPath('blockers.0', 'Place all parts of Understanding the Self for BSIT 1A, including any required labs.');
        $this->postJson($release, ['expectedRevision' => 5])->assertUnprocessable();
        $this->assertDatabaseCount('scheduling.releases', 1);
        $this->getJson($this->termUrl.'/weekly')->assertJsonPath('releaseId', $first);
    }

    public function test_review_compares_the_published_timetable_and_clear_restores_only_scheduling_data(): void
    {
        $draft = $this->draft();
        unset($draft['entries'][1]['proctor']);
        $this->storeDraft($draft);
        $release = $this->termUrl.'/release';
        $command = $this->termUrl.'/commands';
        $this->signIn();
        $this->getJson($release)->assertJsonPath('published', null)->assertJsonPath('canClearEdits', false)
            ->assertJsonCount(2, 'changes')->assertJsonPath('changes.0.before', null);
        $releaseId = $this->postJson($release, ['expectedRevision' => 4])->assertCreated()->json('releaseId');
        $this->getJson($release)->assertJsonPath('published.id', $releaseId)->assertJsonPath('canClearEdits', true)
            ->assertJsonPath('hasScheduleEdits', false)->assertJsonPath('changes', [])
            ->assertJsonMissingPath('draft_checkpoint');

        $setup = $draft['setup'];
        $setup['headcounts']['bsit1a'] = 29;
        $this->postJson($command, ['action' => 'sections', 'expectedRevision' => 4, 'input' => $setup])->assertOk();
        $moved = array_replace($draft['entries'][0], ['start' => 8]);
        $current = $this->getJson($this->termUrl.'/editor')->assertOk()->json();
        $this->postJson($command, ['action' => 'schedule', 'expectedRevision' => 5,
            'input' => ['cards' => $current['cards'], 'entries' => [$moved, $draft['entries'][1]]]])->assertOk();
        $this->getJson($release)->assertJsonPath('revision', 6)->assertJsonPath('published.revision', 4)
            ->assertJsonPath('hasScheduleEdits', true)->assertJsonCount(1, 'changes')
            ->assertJsonPath('changes.0.before.start', 9)->assertJsonPath('changes.0.after.start', 8);
        $this->getJson($this->termUrl.'/weekly')->assertJsonPath('entries.0.start', 9)->assertJsonMissingPath('draft_checkpoint');

        $discard = fn ($revision, $published) => $this->postJson($command, ['action' => 'clear-unpublished', 'expectedRevision' => $revision,
            'input' => ['publishedReleaseId' => $published]]);
        $discard(5, $releaseId)->assertConflict();
        $discard(6, self::TERM)->assertConflict();
        $discard(6, $releaseId)->assertOk()->assertJsonPath('revision', 7)->assertJsonPath('entries.0.start', 9)
            ->assertJsonPath('cards.0.students', 29)->assertJsonPath('setup.headcounts.bsit1a', 29);
        $this->getJson($release)->assertJsonPath('hasScheduleEdits', false)->assertJsonPath('changes', []);
        $this->assertDatabaseCount('scheduling.releases', 1);
    }

    public function test_legacy_release_and_ineligible_checkpoint_cannot_clear_the_draft(): void
    {
        $this->storeDraft($this->draft());
        $release = $this->termUrl.'/release';
        $command = $this->termUrl.'/commands';
        $this->signIn();
        $releaseId = $this->postJson($release, ['expectedRevision' => 4])->assertCreated()->json('releaseId');
        $checkpoint = DB::table('scheduling.releases')->where('id', $releaseId)->value('draft_checkpoint');
        DB::table('scheduling.releases')->where('id', $releaseId)->update(['draft_checkpoint' => null]);
        $this->getJson($release)->assertJsonPath('canClearEdits', false);
        $discard = ['action' => 'clear-unpublished', 'expectedRevision' => 4, 'input' => ['publishedReleaseId' => $releaseId]];
        $this->postJson($command, $discard)->assertUnprocessable();

        DB::table('scheduling.releases')->where('id', $releaseId)->update(['draft_checkpoint' => $checkpoint]);
        DB::table('scheduling.term_faculty')->update(['active' => false]);
        $this->postJson($command, $discard)->assertUnprocessable();
        $this->getJson($this->termUrl.'/editor')->assertJsonPath('revision', 4)->assertJsonPath('entries.0.start', 9);
        $this->assertDatabaseCount('scheduling.releases', 1);
    }

    public function test_builder_rejects_assessments_outside_the_confirmed_semester(): void
    {
        $draft = $this->draft();
        $this->storeDraft($draft);
        $this->signIn();
        $url = $this->termUrl.'/commands';
        $command = ['expectedRevision' => 4, 'action' => 'schedule-builder'];
        $schedule = ['cards' => $draft['cards'], 'entries' => $draft['entries']];
        $schedule['entries'][1]['date'] = '2027-05-28';
        $schedule['entries'][1]['day'] = 4;

        $this->postJson($url, $command + ['input' => ['changes' => [['action' => 'schedule', 'input' => $schedule]]]])
            ->assertUnprocessable()->assertJsonPath('message', 'Choose a date in the confirmed assessment term.');
        $this->getJson($this->termUrl.'/editor')->assertJsonPath('revision', 4)->assertJsonPath('entries.1.date', '2026-11-30');

        $schedule['entries'][1]['date'] = '2026-12-31';
        $schedule['entries'][1]['day'] = 3;
        $this->postJson($url, $command + ['input' => ['changes' => [['action' => 'schedule', 'input' => $schedule]]]])
            ->assertOk()->assertJsonPath('revision', 5)->assertJsonPath('entries.1.date', '2026-12-31');
    }

    public function test_assessment_can_be_placed_and_published_in_a_recurring_class_slot(): void
    {
        $draft = $this->draft();
        unset($draft['entries'][1]['proctor']);
        $this->storeDraft($draft);
        $this->signIn();

        $draft['entries'][1]['start'] = 9;
        $draft['entries'][1]['end'] = 10;
        $this->postJson($this->termUrl.'/commands', [
            'action' => 'schedule',
            'expectedRevision' => 4,
            'input' => ['cards' => $draft['cards'], 'entries' => $draft['entries']],
        ])->assertOk()->assertJsonPath('entries.1.start', 9)
            ->assertJsonCount(0, 'suspensions');

        $this->getJson($this->termUrl.'/release')->assertOk()->assertJsonPath('blockers', []);
        $this->postJson($this->termUrl.'/release', ['expectedRevision' => 5])->assertCreated();
    }

    public function test_builder_saves_ordered_changes_in_one_revision_or_rolls_back_the_entire_draft(): void
    {
        $draft = $this->draft();
        $draft['locked'] = true;
        $this->storeDraft($draft);
        $url = $this->termUrl.'/commands';
        $command = ['expectedRevision' => 4, 'action' => 'schedule-builder'];
        $draft['entries'][0]['start'] = 10;
        $changes = [
            ['action' => 'lock', 'input' => ['locked' => false]],
            ['action' => 'schedule', 'input' => ['cards' => $draft['cards'], 'entries' => $draft['entries']]],
            ['action' => 'suspension', 'input' => ['date' => '2026-12-01', 'placementId' => 'class-meeting', 'suspend' => true]],
        ];

        $this->postJson($url, $command + ['input' => ['changes' => $changes]])->assertUnauthorized();
        $this->signIn();
        $this->postJson($url, $command + ['input' => ['changes' => $changes]])->assertUnprocessable()
            ->assertJsonPath('message', 'Choose a class meeting on a date in this term.');
        $this->getJson($this->termUrl.'/editor')->assertJsonPath('revision', 4)->assertJsonPath('entries.0.start', 9)
            ->assertJsonPath('locked', true);

        $changes[2]['input']['date'] = '2026-11-30';
        $changes[] = ['action' => 'lock', 'input' => ['locked' => true]];
        $this->postJson($url, $command + ['input' => ['changes' => $changes]])->assertOk()
            ->assertJsonPath('revision', 5)->assertJsonPath('entries.0.start', 10)
            ->assertJsonPath('suspensions.0.placementIds.0', 'class-meeting')->assertJsonPath('locked', true);
        $this->postJson($url, $command + ['input' => ['changes' => $changes]])->assertConflict();
    }

    public function test_class_removal_requires_unplacing_and_removing_dependent_assessments_first(): void
    {
        $draft = $this->draft();
        $draft['cards'][0]['parts'] = [90, 90];
        $draft['entries'][0]['end'] = 10.5;
        $draft['entries'][] = array_replace($draft['entries'][0], ['id' => 'class-second', 'part' => 1, 'day' => 1]);
        $this->storeDraft($draft);
        $this->signIn();
        $commands = $this->termUrl.'/commands';
        $schedule = fn ($revision, $cards, $entries) => $this->postJson($commands, [
            'action' => 'schedule', 'expectedRevision' => $revision, 'input' => ['cards' => $cards, 'entries' => $entries],
        ]);
        [$class, $exam, $unrelated] = $draft['cards'];
        [$first, $quiz] = $draft['entries'];

        $schedule(4, [$exam, $unrelated], [$quiz])->assertUnprocessable()->assertJsonPath('message', 'Unplace every booking for Understanding the Self · BSIT 1A before removing its card.');
        $schedule(4, [$class, $unrelated], [$first, $draft['entries'][2]])->assertUnprocessable();
        $schedule(4, $draft['cards'], [$first, $quiz])->assertUnprocessable()->assertJsonPath('message', 'Remove Understanding the Self quiz · BSIT 1A from Built Assessment Card before unplacing its class.');
        $this->getJson($this->termUrl.'/editor')->assertJsonPath('revision', 4)->assertJsonCount(3, 'entries');

        $schedule(4, $draft['cards'], [$first, $draft['entries'][2]])->assertOk();
        $schedule(5, [$class, $unrelated], [$first, $draft['entries'][2]])->assertOk();
        $schedule(6, [$class, $unrelated], [])->assertOk();
        $schedule(7, [$unrelated], [])->assertOk()->assertJsonCount(1, 'cards')->assertJsonPath('revision', 8);
    }

    public function test_unplaced_source_for_an_existing_assessment_cannot_be_deleted_but_an_orphan_can_be_cleared(): void
    {
        $draft = $this->draft();
        [$class, $exam, $unrelated] = $draft['cards'];
        $draft['entries'] = [];
        $this->storeDraft($draft);
        $this->signIn();
        $this->postJson($this->termUrl.'/commands', ['action' => 'schedule', 'expectedRevision' => 4,
            'input' => ['cards' => [$exam, $unrelated], 'entries' => []]])
            ->assertUnprocessable()->assertJsonPath('message', 'Remove Understanding the Self quiz · BSIT 1A from Built Assessment Card before removing its class.');

        $draft['cards'] = [$exam, $unrelated];
        $this->storeDraft($draft);
        $this->postJson($this->termUrl.'/commands', ['action' => 'schedule', 'expectedRevision' => 4,
            'input' => ['cards' => [$exam], 'entries' => []]])->assertOk();
        $this->postJson($this->termUrl.'/commands', ['action' => 'schedule', 'expectedRevision' => 5,
            'input' => ['cards' => [], 'entries' => []]])->assertOk()->assertJsonPath('cards', []);
    }

    public function test_program_and_custom_subject_deletions_protect_built_cards(): void
    {
        $draft = $this->draft();
        $draft['setup']['programs'][] = ['code' => 'BSPILOT', 'name' => 'Pilot Program', 'years' => [1, 0, 0, 0]];
        $draft['cards'] = [array_replace($draft['cards'][0], [
            'section' => 'bsPilot 1A', 'sectionId' => 'manual-section:bspilot 1a',
        ])];
        $draft['entries'] = [];
        $this->storeDraft($draft);
        $this->signIn();
        $setup = $draft['setup'];
        $setup['programs'] = array_values(array_filter($setup['programs'], fn ($program) => $program['code'] !== 'BSPILOT'));
        $commands = $this->termUrl.'/commands';
        $this->postJson($commands, ['action' => 'sections', 'expectedRevision' => 4, 'input' => $setup])
            ->assertUnprocessable()->assertJsonPath('message', 'BSPILOT 1A is used by a built card or booking.');

        $subject = ['id' => 'custom-subject:pilot', 'name' => 'Pilot Subject', 'code' => 'PILOT 101', 'units' => 3, 'labMinutes' => 180];
        $this->postJson($commands, ['action' => 'subject', 'expectedRevision' => 4, 'input' => $subject])->assertOk();
        $later = 'a6731091-5853-44f0-95dc-ad570dae3eb3';
        DB::table('scheduling.terms')->insert([
            'id' => $later, 'academic_year_start' => 2026, 'semester' => 2, 'starts_on' => '2027-01-01', 'ends_on' => '2027-05-31', 'revision' => 1,
        ]);
        $draft['cards'][0]['componentId'] = $subject['id'].':lab';
        unset($draft['cards'][0]['subjectId']);
        DB::table('scheduling.drafts')->insert(['term_id' => $later, 'state' => json_encode($draft, JSON_THROW_ON_ERROR)]);
        $this->postJson($commands, ['action' => 'subject', 'expectedRevision' => 5, 'input' => array_replace($subject, ['labMinutes' => null])])
            ->assertUnprocessable()->assertJsonPath('message', 'A built card or booking still uses this lab in this term or a later term.');
        $this->postJson($commands, ['action' => 'delete-subject', 'expectedRevision' => 5, 'input' => ['id' => $subject['id']]])
            ->assertUnprocessable()->assertJsonPath('message', 'A built card or booking still uses this subject in this term or a later term.');
        DB::table('scheduling.drafts')->where('term_id', $later)->delete();
        $this->postJson($commands, ['action' => 'delete-subject', 'expectedRevision' => 5, 'input' => ['id' => $subject['id']]])->assertOk();
    }

    public function test_custom_subjects_are_external_when_created_or_loaded_from_an_older_definition(): void
    {
        $legacy = ['id' => 'custom-subject:legacy', 'kind' => 'subject', 'name' => 'Legacy Subject', 'code' => 'LEGACY 101',
            'units' => 2, 'minutes' => 120, 'programs' => [], 'custom' => true];
        DB::table('scheduling.subject_revisions')->insert(['subject_id' => $legacy['id'], 'effective_order' => 2026 * 3 + 1,
            'definition' => json_encode($legacy, JSON_THROW_ON_ERROR)]);
        $subject = ['id' => 'custom-subject:new', 'name' => 'New Subject', 'code' => 'NEW 101', 'units' => 3, 'labMinutes' => 180];

        $this->signIn();
        $response = $this->postJson($this->termUrl.'/commands', ['action' => 'subject', 'expectedRevision' => 4, 'input' => $subject]);
        $response->assertOk();
        $stored = DB::table('scheduling.subject_revisions')->where('subject_id', $subject['id'])->value('definition');
        $this->assertTrue(json_decode($stored, true, flags: JSON_THROW_ON_ERROR)['external'] ?? false);

        $catalog = $this->getJson($this->termUrl.'/editor')->assertOk()->json('catalog.references');
        $definitions = array_column($catalog, null, 'id');
        foreach ([$legacy['id'], $subject['id'], $subject['id'].':lab'] as $id) {
            $this->assertTrue($definitions[$id]['external'] ?? false);
        }
        $this->assertArrayHasKey('curriculum:it51', $definitions);
        $this->assertFalse($definitions['curriculum:it51']['external'] ?? false);
    }

    public function test_finalize_requires_both_lecture_and_lab_only_after_the_group_is_started(): void
    {
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 15));
        $this->signIn();
        $draft = $this->draft();
        $lecture = $draft['cards'][0] + ['requiredLabComponentIds' => ['lab-component']];
        $lab = array_replace($draft['cards'][0], [
            'id' => 'lab-1', 'label' => 'GEC 11 Lab', 'componentId' => 'lab-component', 'parts' => [90, 90],
            'lab' => ['lectureId' => $lecture['id'], 'baseSection' => $lecture['section']],
        ]);
        $draft['cards'] = [$lecture, $lab];
        $lectureMeeting = $draft['entries'][0];
        $labMeeting = array_replace($lectureMeeting, [
            'id' => 'lab-meeting-1', 'cardId' => $lab['id'], 'start' => 12, 'end' => 13.5,
        ]);
        $secondLabMeeting = array_replace($labMeeting, ['id' => 'lab-meeting-2', 'part' => 1, 'start' => 13.5, 'end' => 15]);
        $finalize = fn () => $this->postJson($this->termUrl.'/commands', [
            'action' => 'finalize', 'expectedRevision' => 4, 'input' => [],
        ]);

        foreach ([[$lectureMeeting], [$labMeeting, $secondLabMeeting], [$lectureMeeting, $labMeeting]] as $placements) {
            $this->storeDraft(array_replace($draft, ['entries' => $placements]));
            $finalize()->assertUnprocessable();
        }

        $this->storeDraft(array_replace($draft, ['entries' => []]));
        $finalize()->assertOk()
            ->assertJsonPath('term.closed', true)
            ->assertJsonCount(2, 'cards')
            ->assertJsonCount(0, 'entries');
        $this->assertDatabaseCount('scheduling.releases', 0);
    }

    private function signIn(string $email = 'registrar1@cisc.schedflow'): void
    {
        $this->withSession(['schedule_registrar' => ['email' => $email, 'id' => self::REGISTRAR, 'expires' => now()->addHour()->timestamp]]);
    }

    private function storeDraft(array $draft): void
    {
        DB::table('scheduling.drafts')->updateOrInsert(['term_id' => self::TERM], ['state' => json_encode($draft, JSON_THROW_ON_ERROR)]);
    }

    private function draft(): array
    {
        $pair = ['subjectId' => 'curriculum:gec11', 'sectionId' => 'bsit1a', 'section' => 'BSIT 1A',
            'instructor' => 'Fixture Instructor', 'label' => 'GEC 11', 'students' => 34, 'externalSubject' => true];
        $class = $pair + ['id' => 'class-1', 'mode' => 'schedule', 'subject' => 'Understanding the Self',
            'parts' => [180], 'components' => ['faculty' => '', 'subject' => 'curriculum:gec11', 'section' => 'bsit1a']];
        $exam = $pair + ['id' => 'exam-1', 'mode' => 'exam', 'subject' => 'Understanding the Self quiz',
            'assessmentType' => 'Quiz', 'parts' => [60], 'examSubject' => 'Understanding the Self'];

        return ['setup' => app(ClassCatalog::class)->defaults(), 'cards' => [$class, $exam, array_replace($class, [
            'id' => 'unplaced', 'sectionId' => 'bsit1b', 'section' => 'BSIT 1B',
        ])], 'entries' => [
            ['id' => 'class-meeting', 'cardId' => 'class-1', 'part' => 0, 'day' => 0, 'start' => 9, 'end' => 12,
                'mode' => 'schedule', 'roomId' => 'g3', 'roomLabel' => 'CISC Room 1', 'subject' => $class['subject']] + $pair,
            ['id' => 'exam-meeting', 'cardId' => 'exam-1', 'part' => 0, 'day' => 0, 'start' => 13, 'end' => 14,
                'mode' => 'exam', 'roomId' => 'g3', 'roomLabel' => 'CISC Room 1', 'date' => '2026-11-30', 'subject' => $exam['subject'],
                'proctor' => 'Private Proctor', 'assessmentType' => 'Quiz'] + $pair,
        ], 'suspensions' => [], 'locked' => false, 'externalLocked' => false];
    }
}
