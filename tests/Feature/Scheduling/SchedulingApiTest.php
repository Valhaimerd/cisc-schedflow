<?php

namespace Tests\Feature\Scheduling;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Psr\Log\LoggerInterface;

class SchedulingApiTest extends TukiTestCase
{
    private const BASE = '/api/v1/terms/'.self::TERM;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 1));
        $this->installIntakeFixture();
        DB::connection()->getPdo()->sqliteCreateFunction('pg_advisory_xact_lock', fn ($id) => null, 1);
        foreach (['starts_on', 'ends_on', 'early_close_on', 'finalized_at'] as $column) {
            DB::statement("alter table scheduling.terms add column $column text");
        }
        DB::table('scheduling.terms')->where('id', self::TERM)->update(['starts_on' => '2026-08-01', 'ends_on' => '2026-12-31']);
        DB::statement('alter table scheduling.drafts add column updated_at text');
        DB::statement('alter table scheduling.drafts add column updated_by text');
        DB::statement('create table scheduling.term_faculty (term_id text, id text, name text, cisc integer, active integer)');
        DB::statement('create table scheduling.subject_revisions (subject_id text, effective_order integer, definition text, unique(subject_id,effective_order))');
        DB::table('scheduling.term_faculty')->insert(['term_id' => self::TERM, 'id' => 'teacher-a', 'name' => 'Fictional A', 'active' => true, 'cisc' => true]);
    }

    private function card(): array
    {
        return ['id' => 'lecture', 'mode' => 'schedule', 'subject' => 'Research Methods for IT', 'label' => 'IT 95',
            'subjectId' => 'curriculum:it95', 'section' => 'BSIT 3A', 'sectionId' => 'bsit3a', 'instructor' => 'Fictional A',
            'students' => null, 'parts' => [180], 'components' => ['faculty' => 'teacher-a', 'subject' => 'curriculum:it95', 'section' => 'bsit3a']];
    }

    public function test_api_reads_published_terms_and_requires_a_registrar_for_private_drafts(): void
    {
        $this->getJson('/api/v1/terms?q=2026&limit=1')->assertOk()->assertJsonPath('data.0.id', self::TERM)
            ->assertJsonPath('meta.page', 1)->assertJsonPath('meta.total', 1);
        $this->getJson(self::BASE.'/weekly?mode=schedule')->assertOk()->assertJsonPath('data', []);
        $this->getJson(self::BASE.'/cards')->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
        $this->getJson('/api/v1/nothing')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
        $this->getJson('/api/v1/auth/session')->assertOk()->assertJsonStructure(['csrfToken']);
        $this->postJson('/api/v1/auth/login', ['email' => 'invalid'])->assertBadRequest()->assertJsonPath('error.details.0.field', 'email');
        $this->getJson('/schedules/terms/'.self::TERM.'/editor')->assertUnauthorized()->assertJsonStructure(['message', 'error' => ['code', 'message', 'details']]);
        $this->getJson('/api/v1/terms', ['Origin' => 'https://unrelated.example.test'])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_cards_and_placements_use_one_private_draft_and_the_workspace_revision(): void
    {
        $this->actor();
        $cards = self::BASE.'/cards';
        $slots = self::BASE.'/placements';
        $create = ['expectedRevision' => 8, 'data' => $this->card()];
        $this->postJson($cards, $create)->assertCreated()->assertHeader('Location', url($cards.'/lecture'))->assertJsonPath('revision', 9);
        $this->postJson($cards, array_replace($create, ['expectedRevision' => 9]))->assertConflict();
        $this->putJson($cards.'/lecture', ['expectedRevision' => 8, 'data' => $this->card()])->assertConflict();
        $this->putJson($cards.'/lecture', ['expectedRevision' => 9, 'data' => array_replace($this->card(), ['parts' => [90]])])->assertOk()->assertJsonPath('data.parts.0', 90);
        $this->getJson($cards.'?q=research&sort=-label&limit=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', 'lecture');
        $this->getJson($cards.'/lecture')->assertOk()->assertJsonPath('revision', 10);
        $ab = ['id' => 'meeting', 'cardId' => 'lecture', 'part' => 0, 'roomId' => 'g3', 'day' => 0, 'start' => 9];
        $this->postJson($slots, ['expectedRevision' => 10, 'data' => $ab])->assertCreated()->assertJsonPath('data.end', 10.5);
        $this->deleteJson($cards.'/lecture', ['expectedRevision' => 11])->assertUnprocessable()->assertJsonPath('error.code', 'BUSINESS_RULE');
        $this->putJson($slots.'/meeting', ['expectedRevision' => 11, 'data' => array_replace($ab, ['day' => 2])])->assertOk()->assertJsonPath('data.day', 2);
        $this->getJson($slots.'/meeting')->assertOk()->assertJsonPath('data.day', 2);
        $this->getJson($slots.'?page=1&limit=1&mode=schedule')->assertOk()->assertJsonPath('meta.total_pages', 1);
        $this->deleteJson($slots.'/meeting', ['expectedRevision' => 12])->assertNoContent();
        $this->deleteJson($cards.'/lecture', ['expectedRevision' => 13])->assertNoContent();
        $this->getJson($slots.'/meeting')->assertNotFound();
        $this->getJson($cards.'/lecture')->assertNotFound();
        $this->assertDatabaseCount('scheduling.releases', 0);
    }

    public function test_health_and_reference_are_public_and_do_not_require_a_session_or_database(): void
    {
        config(['app.version' => 'test-sha']);
        $this->getJson('/api/health')->assertOk()->assertExactJson(['status' => 'ok', 'database' => 'connected', 'version' => 'test-sha']);
        config(['database.default' => 'offline-test']);
        $this->getJson('/api/health')->assertStatus(503)->assertExactJson(['status' => 'unavailable', 'database' => 'unavailable', 'version' => 'test-sha']);
        $this->get('/api/docs')->assertOk()->assertSee('SwaggerUIBundle');
        $file = $this->get('/api/openapi.yaml')->assertOk()->baseResponse->getFile();
        $this->assertStringContainsString('/api/health', $file->getContent());
    }

    public function test_reference_documents_every_scheduling_and_api_operation(): void
    {
        $source = base_path('docs/03-api/openapi.yaml');
        $this->assertFileEquals($source, base_path('docs/api/openapi.yaml'));
        $contract = json_decode(file_get_contents($source), true, flags: JSON_THROW_ON_ERROR);
        $expected = [];
        foreach (Route::getRoutes() as $route) {
            $uri = '/'.$route->uri();
            if (! preg_match('#^/(schedules|api|internal/tuki)/#', $uri)) {
                continue;
            }
            $paths = str_contains($uri, '{resource}')
                ? array_map(fn ($resource) => str_replace('{resource}', $resource, $uri), ['cards', 'placements'])
                : [$uri];
            foreach ($paths as $path) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $expected[] = $method.' '.$path;
                }
            }
        }
        $actual = [];
        foreach ($contract['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                $actual[] = strtoupper($method).' '.$path;
                $this->assertArrayHasKey('security', $operation);
                $this->assertNotEmpty($operation['x-role']);
                $this->assertNotEmpty($operation['responses']);
            }
        }
        $this->assertEqualsCanonicalizing($expected, $actual);
    }

    public function test_request_log_contains_only_method_route_template_and_status(): void
    {
        $logger = \Mockery::mock(LoggerInterface::class);
        Log::shouldReceive('channel')->with('requests')->andReturn($logger);
        $logger->shouldReceive('log')->once()->with('warning', 'Scheduling HTTP request', [
            'method' => 'GET', 'route' => 'api/v1/terms/{term}/{resource}', 'status' => 401,
        ]);
        $this->getJson(self::BASE.'/cards?q=private-value')->assertUnauthorized();
        $logger->shouldReceive('log')->once()->with('warning', 'Scheduling HTTP request', [
            'method' => 'POST', 'route' => 'internal/tuki/{task}', 'status' => 404,
        ]);
        $this->postJson('/internal/tuki/work')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_versioned_login_requires_csrf_and_establishes_a_shared_workspace_session(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        config([
            'scheduling.registrar_email' => 'registrar@example.test',
            'scheduling.supabase_url' => 'https://identity.example.test',
            'scheduling.supabase_key' => 'test-only',
        ]);
        Http::fake(['https://identity.example.test/*' => Http::response([
            'user' => ['id' => self::OWNER, 'email' => 'registrar@example.test', 'email_confirmed_at' => '2026-01-01'],
            'expires_in' => 3600,
        ])]);
        $login = ['email' => 'registrar@example.test', 'password' => 'test-only'];
        $this->postJson('/api/v1/auth/login', $login)->assertForbidden()->assertJsonPath('error.code', 'CSRF_MISMATCH');
        $token = $this->getJson('/api/v1/auth/session')->assertOk()->json('csrfToken');
        $signed = $this->postJson('/api/v1/auth/login', $login, ['X-CSRF-TOKEN' => $token])->assertOk()->assertJsonPath('registrar', true);
        $this->assertNotSame($token, $signed->json('csrfToken'));
        $this->getJson(self::BASE.'/cards')->assertOk();
        $this->deleteJson('/api/v1/auth/session', ['_token' => $signed->json('csrfToken')])->assertOk()->assertJsonPath('registrar', false);
        $this->getJson(self::BASE.'/cards')->assertUnauthorized();
    }

    public function test_faculty_cannot_edit_drafts_and_invalid_requests_use_the_versioned_error_envelope(): void
    {
        config(['scheduling.faculty_enabled' => true]);
        DB::statement('create table scheduling.faculty_accounts (auth_id text, faculty_id text)');
        DB::table('scheduling.faculty_accounts')->insert(['auth_id' => self::OWNER, 'faculty_id' => 'teacher-a']);
        $this->withSession(['schedule_faculty' => ['id' => self::OWNER, 'expires' => now()->addHour()->timestamp]]);
        $this->getJson(self::BASE.'/cards')->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
        $this->getJson(self::BASE.'/placements')->assertForbidden();
        $this->actor();
        $this->getJson(self::BASE.'/cards?sort=invalid')->assertBadRequest()->assertJsonPath('error.details.0.field', 'sort');
        $this->call('POST', self::BASE.'/cards', [], [], [], ['CONTENT_TYPE' => 'text/plain'], 'hello')
            ->assertStatus(415)->assertJsonPath('error.code', 'UNSUPPORTED_MEDIA_TYPE');
        $this->call('POST', self::BASE.'/cards', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{')
            ->assertBadRequest()->assertJsonPath('error.code', 'INVALID_INPUT');
    }

    public function test_existing_imported_identifiers_can_be_read_through_their_encoded_url(): void
    {
        $this->actor();
        $existing = array_replace($this->card(), ['id' => 'source/lecture A']);
        DB::table('scheduling.drafts')->updateOrInsert(['term_id' => self::TERM], [
            'state' => json_encode(['cards' => [$existing], 'entries' => []], JSON_THROW_ON_ERROR),
        ]);
        $this->getJson(self::BASE.'/cards/'.rawurlencode($existing['id']))->assertOk()->assertJsonPath('data.id', $existing['id']);
    }
}
