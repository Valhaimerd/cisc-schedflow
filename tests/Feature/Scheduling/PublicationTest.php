<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassCatalog;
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
        DB::statement('create table scheduling.releases (id text primary key, term_id text, working_revision integer, published_at text, published_by text, entries text, unique (term_id, working_revision))');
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
