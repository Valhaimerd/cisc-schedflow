<?php

namespace Tests\Feature\Scheduling;

use App\Scheduling\ClassCatalog;
use App\Scheduling\DraftRules;
use App\Scheduling\FacultyRelease;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FacultyRequirementsTest extends TestCase
{
    private const TERM = 'a6731091-5853-44f0-95dc-ad570dae3eb1';

    private const FUTURE = 'a6731091-5853-44f0-95dc-ad570dae3eb2';

    private const TEACHER = 'a6731091-5853-44f0-95dc-ad570dae3eb3';

    private const COLLEAGUE = 'a6731091-5853-44f0-95dc-ad570dae3eb4';

    private const REGISTRAR = 'a6731091-5853-44f0-95dc-ad570dae3eb5';

    protected function setUp(): void
    {
        parent::setUp();
        config(['scheduling.enabled' => true, 'scheduling.faculty_enabled' => true, 'scheduling.registrar_id' => self::REGISTRAR]);
        $this->travelTo(now('Asia/Manila')->setDate(2026, 11, 30));
        DB::connection()->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock', fn ($id) => null, 1);
        DB::statement("attach database ':memory:' as scheduling");
        DB::statement('create table scheduling.terms (id text primary key, academic_year_start integer, semester integer, starts_on text, ends_on text, early_close_on text, finalized_at text, calendar_confirmed integer, revision integer, faculty_planning_open integer, unique(academic_year_start, semester))');
        DB::statement('create table scheduling.releases (id text primary key, term_id text, working_revision integer, entries text, faculty_meetings text)');
        DB::statement('create table scheduling.drafts (term_id text primary key, state text, updated_at text, updated_by text)');
        DB::statement('create table scheduling.term_non_teaching_dates (term_id text, date text)');
        DB::statement('create table scheduling.term_faculty (term_id text, id text, name text, cisc integer, active integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text)');
        DB::statement('create table scheduling.faculty_accounts (auth_id text, faculty_id text)');
        DB::statement('create table scheduling.faculty_preferences (term_id text, faculty_id text, min_subjects integer, max_subjects integer, min_units integer, max_units integer, choices text, revision integer, updated_by text, updated_at text)');
        DB::statement('create table scheduling.faculty_assessment_requests (id text, term_id text, faculty_id text, source_card_id text, section_id text, subject_id text, section text, subject text, assessment_type text, room_type text, preferred_start_date text, preferred_end_date text, assessment_card_id text, revision integer default 1, withdrawn_at text, created_at text, updated_at text, created_by text, reviewed_by text)');
        DB::table('scheduling.terms')->insert([
            ['id' => self::TERM, 'academic_year_start' => 2026, 'semester' => 1, 'starts_on' => '2026-08-01', 'ends_on' => '2026-12-31', 'early_close_on' => '2026-12-01', 'calendar_confirmed' => 1, 'revision' => 1, 'faculty_planning_open' => 0],
            ['id' => self::FUTURE, 'academic_year_start' => 2026, 'semester' => 2, 'starts_on' => '2027-01-01', 'ends_on' => '2027-05-31', 'early_close_on' => '2027-05-01', 'calendar_confirmed' => 1, 'revision' => 1, 'faculty_planning_open' => 0],
        ]);
        DB::table('scheduling.faculty_accounts')->insert([
            ['auth_id' => self::TEACHER, 'faculty_id' => 'teacher'],
            ['auth_id' => self::COLLEAGUE, 'faculty_id' => 'colleague'],
        ]);
        foreach ([self::TERM, self::FUTURE] as $id) {
            DB::table('scheduling.term_faculty')->insert([
                ['term_id' => $id, 'id' => 'teacher', 'name' => 'Fixture Teacher', 'active' => true, 'cisc' => true],
                ['term_id' => $id, 'id' => 'colleague', 'name' => 'Fixture Colleague', 'active' => true, 'cisc' => true],
            ]);
        }
    }

    public function test_future_planning_and_published_schedule_access_are_separate(): void
    {
        $weekly = '/schedules/terms/'.self::FUTURE.'/weekly';
        $preferences = '/schedules/terms/'.self::FUTURE.'/faculty-requirements';
        $this->getJson($weekly)->assertNotFound();
        $this->faculty()->getJson($preferences)->assertNotFound();
        $this->registrar()->putJson($preferences.'/planning', ['open' => true])->assertOk();
        $this->faculty()->getJson('/schedules/terms')->assertJsonCount(1, 'terms')->assertJsonPath('planningTerms.0.id', self::FUTURE);
        $this->getJson($weekly)->assertNotFound();
        $this->getJson($preferences)->assertJsonPath('preferencesOpen', true)->assertJsonPath('requestsOpen', false);

        $draft = $this->draft();
        $this->release(self::FUTURE, $draft);
        $this->getJson('/schedules/terms')->assertJsonPath('terms.1.id', self::FUTURE);
        $this->getJson($weekly.'?mode=exam')->assertOk()->assertJsonPath('entries.0.instructorId', 'teacher')
            ->assertJsonPath('entries.0.proctorId', 'colleague')->assertJsonMissingPath('entries.0.cardId');
        $this->deleteJson('/schedules/session')->assertOk();
        $this->getJson($weekly)->assertNotFound();
        $this->getJson('/schedules/terms')->assertJsonCount(1, 'terms')->assertJsonCount(0, 'planningTerms');
    }

    public function test_private_preferences_and_lab_load_use_distinct_assignment_owners(): void
    {
        $url = '/schedules/terms/'.self::TERM.'/faculty-requirements';
        $draft = $this->draft();
        $this->saveDraft($draft);
        $input = ['expectedRevision' => 0, 'minSubjects' => 3, 'maxSubjects' => 12, 'minUnits' => 6, 'maxUnits' => 24,
            'years' => [], 'subjects' => [], 'sections' => []];
        $this->getJson($url)->assertUnauthorized();
        $this->faculty()->putJson($url.'/preferences', array_replace($input, ['maxUnits' => 25]))->assertUnprocessable();
        $sections = array_column($this->getJson($url)->assertOk()->json('options.sections'), 'id');
        $this->assertGreaterThanOrEqual(9, count($sections));
        $this->putJson($url.'/preferences', array_replace($input, ['sections' => array_slice($sections, 0, 9)]))
            ->assertUnprocessable()->assertJsonValidationErrors('sections');
        $this->putJson($url.'/preferences', array_replace($input, ['subjects' => ['retired-unavailable']]))->assertUnprocessable();
        $this->putJson($url.'/preferences', $input)->assertOk()->assertJsonPath('preference.revision', 1);
        $this->putJson($url.'/preferences', $input)->assertConflict();
        $this->faculty(self::COLLEAGUE)->getJson($url)->assertJsonPath('preference', null);

        $this->registrar()->getJson($url)->assertJsonPath('faculty.1.load.subjects', 1)->assertJsonPath('faculty.1.load.units', 4);
        $draft['cards'][2]['components']['faculty'] = 'colleague';
        $draft['cards'][2]['instructor'] = 'Fixture Colleague';
        $this->saveDraft($draft);
        $this->getJson($url)->assertJsonPath('faculty.1.load.units', 3)->assertJsonPath('faculty.0.load.units', 1)
            ->assertJsonPath('faculty.0.load.subjects', 1)->assertJsonPath('faculty.1.preference.maxUnits', 24);
    }

    public function test_requests_require_own_published_placement_and_track_an_explicit_link(): void
    {
        $url = '/schedules/terms/'.self::TERM.'/faculty-requirements';
        $draft = $this->draft();
        $this->saveDraft($draft);
        $request = ['sourceId' => 'lecture', 'type' => 'Quiz', 'roomType' => 'lecture'];
        $this->faculty()->postJson($url.'/requests', $request)->assertUnprocessable();
        $released = $draft;
        array_pop($released['entries']);
        $this->release(self::TERM, $released);
        $this->faculty(self::COLLEAGUE)->postJson($url.'/requests', $request)->assertUnprocessable();
        $this->faculty()->postJson($url.'/requests', array_replace($request, ['sourceId' => 'lab-a']))->assertUnprocessable();
        $id = $this->postJson($url.'/requests', $request)->assertOk()->json('id');
        $this->postJson($url.'/requests', $request)->assertJsonPath('id', $id);
        $this->getJson($url)->assertJsonPath('requests.0.status', 'requested')->assertJsonMissingPath('requests.0.candidates');
        $this->faculty(self::COLLEAGUE)->getJson($url)->assertJsonCount(0, 'requests');
        $this->registrar()->getJson($url)->assertOk()
            ->assertJsonPath('requests.0.id', $id)
            ->assertJsonPath('requests.0.facultyName', 'Fixture Teacher')
            ->assertJsonPath('requests.0.section', 'BSIT 2A')
            ->assertJsonPath('requests.0.type', 'Quiz')
            ->assertJsonPath('requests.0.roomType', 'lecture')
            ->assertJsonPath('requests.0.placed', false)
            ->assertJsonPath('requests.0.alreadyBuilt', true)
            ->assertJsonPath('requests.0.candidates.0.id', 'assessment');
        $this->postJson('/schedules/terms/'.self::TERM.'/commands', ['action' => 'build-assessment-request', 'expectedRevision' => 1,
            'input' => ['requestId' => $id, 'expectedRequestRevision' => 1]])->assertUnprocessable()
            ->assertJsonPath('message', 'An assessment card already exists for this subject, section, and type.');
        $this->saveDraft($released);
        $this->putJson($url.'/requests/'.$id.'/card', ['cardId' => 'assessment', 'expectedRevision' => 1])->assertOk();
        $this->getJson($url)->assertJsonPath('requests.0.status', 'built')->assertJsonPath('requests.0.placed', false);
        $this->faculty()->getJson($url)->assertJsonPath('requests.0.status', 'requested');

        $this->saveDraft($draft);
        $this->registrar()->getJson($url)->assertJsonPath('requests.0.status', 'placed')->assertJsonPath('requests.0.placed', true);
        $this->faculty()->getJson($url)->assertJsonPath('requests.0.status', 'requested')->assertJsonMissingPath('requests.0.placed');
        $this->deleteJson($url.'/requests/'.$id, ['expectedRevision' => 2])->assertUnprocessable();
        $this->release(self::TERM, $draft, 2);
        $this->getJson($url)->assertJsonPath('requests.0.status', 'published');
        $this->getJson('/schedules/terms/'.self::TERM.'/weekly')->assertJsonMissingPath('entries.0.cardId');
        $draft['entries'] = array_values(array_filter($draft['entries'], fn ($entry) => $entry['mode'] !== 'exam'));
        $this->saveDraft($draft);
        $this->registrar()->getJson($url)->assertJsonPath('requests.0.status', 'published')->assertJsonPath('requests.0.placed', false);
    }

    public function test_withdrawn_requests_disappear_for_faculty_and_registrars_and_can_be_replaced(): void
    {
        $url = '/schedules/terms/'.self::TERM.'/faculty-requirements';
        $draft = $this->draft();
        $this->saveDraft($draft);
        $this->release(self::TERM, $draft);
        $input = ['sourceId' => 'lecture', 'type' => 'Quiz', 'roomType' => 'lecture'];
        $id = $this->faculty()->postJson($url.'/requests', $input)->assertOk()->json('id');

        $this->faculty(self::COLLEAGUE)->deleteJson($url.'/requests/'.$id, ['expectedRevision' => 1])->assertNotFound();
        $this->faculty()->deleteJson($url.'/requests/'.$id, ['expectedRevision' => 1])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'requests');
        $this->registrar()->getJson($url)->assertOk()->assertJsonCount(0, 'requests');

        $replacement = $this->faculty()->postJson($url.'/requests', $input)->assertOk()->json('id');
        $this->assertNotSame($id, $replacement);
        $this->getJson($url)->assertJsonCount(1, 'requests')->assertJsonPath('requests.0.id', $replacement);
    }

    public function test_registrar_builds_and_links_a_requested_lab_assessment_in_one_write(): void
    {
        $url = '/schedules/terms/'.self::TERM.'/faculty-requirements';
        $commands = '/schedules/terms/'.self::TERM.'/commands';
        $draft = $this->draft() + ['setup' => app(ClassCatalog::class)->defaults(), 'locked' => false, 'externalLocked' => false, 'suspensions' => []];
        $draft['cards'] = array_map(fn ($card) => $card + ['students' => null], array_slice($draft['cards'], 0, 2));
        $draft['entries'] = array_slice($draft['entries'], 0, 3);
        $draft['cards'][0]['requiredLabComponentIds'] = ['curriculum:it51a'];
        $draft['cards'][1] = array_replace($draft['cards'][1], [
            'componentId' => 'curriculum:it51a', 'label' => 'IT51A', 'subject' => 'Computer Architecture, Lab',
        ]);
        $draft['entries'][2] = array_replace($draft['entries'][2], $draft['cards'][1], ['day' => 1]);
        $term = DB::table('scheduling.terms')->where('id', self::TERM)->first();
        $draft = app(DraftRules::class)->schedule($draft, $draft, app(ClassCatalog::class)->forTerm($term, $draft['setup']), $term);
        $this->saveDraft($draft);
        $this->release(self::TERM, $draft);
        $id = $this->faculty()->postJson($url.'/requests', [
            'sourceId' => 'lab-a', 'type' => 'Practical', 'roomType' => 'lab', 'preferredStartDate' => '2026-12-07',
        ])->assertOk()->json('id');
        $command = ['action' => 'build-assessment-request', 'expectedRevision' => 1,
            'input' => ['requestId' => $id, 'expectedRequestRevision' => 1]];
        $this->postJson($commands, $command)->assertUnauthorized();
        $this->registrar()->getJson($url)->assertJsonPath('requests.0.alreadyBuilt', false);
        $this->saveDraft(array_replace($draft, ['locked' => true]));
        $this->postJson($commands, $command)->assertUnprocessable()->assertJsonPath('message', 'Unlock the schedule before changing assessments.');
        $this->getJson($url)->assertJsonPath('requests.0.status', 'requested');
        $this->saveDraft(array_replace($draft, ['entries' => array_slice($draft['entries'], 0, 2)]));
        $this->postJson($commands, $command)->assertUnprocessable()
            ->assertJsonPath('message', 'This request needs an active instructor and a matching published, fully placed class.');
        $this->saveDraft($draft);

        DB::statement('create table scheduling.tuki_proposals (
            id text primary key, owner_id text, term_id text, status text, version integer, base_revision integer, candidate text
        )');
        $proposal = ['id' => 'a6731091-5853-44f0-95dc-ad570dae3eb6', 'version' => 1];
        $savedState = DB::table('scheduling.drafts')->where('term_id', self::TERM)->value('state');
        $requests = DB::table('scheduling.faculty_assessment_requests')->where('id', $id);
        $requestBefore = $requests->first();
        DB::table('scheduling.tuki_proposals')->insert($proposal + [
            'owner_id' => self::REGISTRAR, 'term_id' => self::TERM, 'status' => 'pending', 'base_revision' => 1, 'candidate' => $savedState,
        ]);
        $this->postJson($commands, $command + ['proposal' => $proposal])->assertConflict()
            ->assertJsonPath('message', 'Approve or decline the pending Tuki proposal before making this change.');
        $this->assertSame($savedState, DB::table('scheduling.drafts')->where('term_id', self::TERM)->value('state'));
        $this->assertSame($savedState, DB::table('scheduling.tuki_proposals')->where('id', $proposal['id'])->value('candidate'));
        $this->assertEquals($requestBefore, $requests->first());
        DB::table('scheduling.tuki_proposals')->where('id', $proposal['id'])->delete();

        $response = $this->postJson($commands, $command);
        $this->assertSame(200, $response->status(), (string) $response->json('message'));
        $built = $response->assertJsonPath('revision', 2)->assertJsonCount(3, 'entries')
            ->assertJsonPath('cards.0.mode', 'exam')->assertJsonPath('cards.0.assessmentType', 'Practical')
            ->assertJsonPath('cards.0.subjectId', 'curriculum:it51')->assertJsonPath('cards.0.componentId', 'curriculum:it51a')
            ->assertJsonPath('cards.0.section', 'BSIT 2A')->assertJsonPath('cards.0.instructor', 'Fixture Teacher')
            ->assertJsonPath('cards.0.parts', [60])->assertJsonMissingPath('cards.0.proctor')->json('cards.0.id');
        $this->getJson($url)->assertJsonPath('requests.0.assessmentCardId', $built)->assertJsonPath('requests.0.alreadyBuilt', true)
            ->assertJsonPath('requests.0.status', 'built')->assertJsonPath('requests.0.placed', false)
            ->assertJsonPath('requests.0.preferredStartDate', '2026-12-07');

        $this->postJson($commands, $command)->assertConflict();
        $this->postJson($commands, array_replace($command, ['expectedRevision' => 2,
            'input' => ['requestId' => $id, 'expectedRequestRevision' => 2]]))->assertUnprocessable();
        $this->getJson('/schedules/terms/'.self::TERM.'/editor')->assertJsonPath('revision', 2)->assertJsonCount(3, 'cards');
    }

    public function test_assessment_requests_accept_an_optional_day_or_ordered_term_date_range(): void
    {
        $url = '/schedules/terms/'.self::TERM.'/faculty-requirements';
        $draft = $this->draft();
        $this->saveDraft($draft);
        $this->release(self::TERM, $draft);
        $input = ['sourceId' => 'lecture', 'type' => 'Quiz', 'roomType' => 'lecture'];
        $window = ['preferredStartDate' => '2026-12-07', 'preferredEndDate' => '2026-12-15'];

        $this->faculty()->postJson($url.'/requests', $input + ['preferredEndDate' => '2026-12-15'])
            ->assertUnprocessable()->assertJsonValidationErrors('preferredStartDate');
        $this->postJson($url.'/requests', $input + array_replace($window, ['preferredEndDate' => '2026-12-06']))
            ->assertUnprocessable()->assertJsonValidationErrors('preferredEndDate');
        $this->postJson($url.'/requests', $input + array_replace($window, ['preferredEndDate' => '2027-01-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('preferredEndDate');
        $this->postJson($url.'/requests', $input + ['preferredStartDate' => '2026-11-31'])
            ->assertUnprocessable()->assertJsonValidationErrors('preferredStartDate');

        $id = $this->postJson($url.'/requests', $input + $window)->assertOk()->json('id');
        $this->postJson($url.'/requests', $input + $window)->assertJsonPath('id', $id);
        $this->postJson($url.'/requests', $input + array_replace($window, ['preferredEndDate' => '2026-12-14']))->assertConflict();
        $this->getJson($url)->assertJsonPath('requests.0.preferredStartDate', '2026-12-07')
            ->assertJsonPath('requests.0.preferredEndDate', '2026-12-15');
        $this->registrar()->getJson($url)->assertJsonPath('requests.0.preferredStartDate', '2026-12-07')
            ->assertJsonPath('requests.0.preferredEndDate', '2026-12-15');

        $path = $url.'/requests/'.$id;
        $this->faculty()->putJson($path, $input + ['expectedRevision' => 1])->assertOk();
        $this->getJson($url)->assertJsonPath('requests.0.preferredEndDate', '2026-12-15');
        $this->putJson($path, $input + ['expectedRevision' => 2, 'preferredStartDate' => '2026-12-09', 'preferredEndDate' => null])->assertOk();
        $this->getJson($url)->assertJsonPath('requests.0.preferredStartDate', '2026-12-09')
            ->assertJsonPath('requests.0.preferredEndDate', null);
        $this->putJson($path, $input + ['expectedRevision' => 3, 'preferredStartDate' => null, 'preferredEndDate' => null])->assertOk();
        $this->getJson($url)->assertJsonPath('requests.0.preferredStartDate', fn ($date) => $date === null)
            ->assertJsonPath('requests.0.preferredEndDate', fn ($date) => $date === null);
    }

    private function faculty(string $id = self::TEACHER): self
    {
        $this->flushSession();

        return $this->withSession(['schedule_faculty' => ['id' => $id, 'expires' => now()->addHour()->timestamp]]);
    }

    private function registrar(): self
    {
        $this->flushSession();

        return $this->withSession(['schedule_registrar' => ['id' => self::REGISTRAR, 'email' => config('scheduling.registrar_email'), 'expires' => now()->addHour()->timestamp]]);
    }

    private function draft(): array
    {
        $subject = 'curriculum:it51';
        $base = ['mode' => 'schedule', 'subjectId' => $subject, 'subject' => 'Computer Architecture', 'sectionId' => 'bsit2a',
            'section' => 'BSIT 2A', 'instructor' => 'Fixture Teacher', 'label' => 'IT51', 'parts' => [60, 60],
            'components' => ['faculty' => 'teacher', 'section' => 'bsit2a', 'subject' => $subject]];
        $cards = [
            ['id' => 'lecture'] + $base,
            ['id' => 'lab-a', 'lab' => ['groupId' => 'a', 'lectureId' => 'lecture', 'baseSection' => 'BSIT 2A'], 'parts' => [180]] + $base,
            ['id' => 'lab-b', 'lab' => ['groupId' => 'b', 'lectureId' => 'lecture', 'baseSection' => 'BSIT 2A'], 'parts' => [180]] + $base,
            ['id' => 'assessment', 'mode' => 'exam', 'assessmentType' => 'Quiz', 'parts' => [60], 'proctor' => 'Fixture Colleague'] + $base,
        ];
        $entries = [];
        foreach ($cards as $card) {
            foreach ($card['parts'] as $part => $minutes) {
                $entries[] = [
                    'id' => $card['id'].'-'.$part, 'cardId' => $card['id'], 'part' => $part, 'roomId' => 'g1',
                    'day' => 0, 'start' => 8 + $part, 'end' => 8 + $part + $minutes / 60,
                    'date' => $card['mode'] === 'exam' ? '2026-11-30' : null,
                ] + $card;
            }
        }

        return ['cards' => $cards, 'entries' => $entries];
    }

    private function saveDraft(array $draft): void
    {
        DB::table('scheduling.drafts')->updateOrInsert(['term_id' => self::TERM], ['state' => json_encode($draft, JSON_THROW_ON_ERROR)]);
    }

    private function release(string $term, array $draft, int $revision = 1): void
    {
        $entries = $draft['entries'];
        $roster = DB::table('scheduling.term_faculty')->where('term_id', $term)->get();
        DB::table('scheduling.releases')->insert([
            'id' => $term.'-'.$revision, 'term_id' => $term, 'working_revision' => $revision,
            'entries' => json_encode($entries, JSON_THROW_ON_ERROR),
            'faculty_meetings' => json_encode(FacultyRelease::meetings($draft, $entries, $roster), JSON_THROW_ON_ERROR),
        ]);
    }
}
