<?php

namespace Tests\Feature\Scheduling;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FacultyAccessTest extends TestCase
{
    private const USER = 'a6731091-5853-44f0-95dc-ad570dae3eb1';

    public function test_verified_bound_faculty_gets_a_session_without_registrar_access(): void
    {
        config([
            'scheduling.enabled' => true,
            'scheduling.faculty_enabled' => true,
            'scheduling.supabase_url' => 'https://example.test',
            'scheduling.supabase_key' => 'test-key',
        ]);
        DB::statement("attach database ':memory:' as scheduling");
        DB::statement('create table scheduling.faculty_accounts (auth_id text, email text, faculty_id text)');
        DB::table('scheduling.faculty_accounts')->insert([
            'auth_id' => self::USER, 'email' => 'faculty1@cisc.schedflow', 'faculty_id' => 'teacher',
        ]);
        Http::preventStrayRequests();
        Http::fakeSequence()
            ->push(['user' => ['id' => 'a6731091-5853-44f0-95dc-ad570dae3eb2', 'email' => 'faculty1@cisc.schedflow', 'email_confirmed_at' => '2026-11-30'], 'expires_in' => 3600])
            ->push(['user' => ['id' => self::USER, 'email' => 'faculty1@cisc.schedflow', 'email_confirmed_at' => '2026-11-30'], 'expires_in' => 3600, 'access_token' => 'fixture-token']);

        $credentials = ['email' => 'faculty1@cisc.schedflow', 'password' => 'fixture-password'];
        $this->postJson('/schedules/session', $credentials)->assertUnauthorized();
        $this->postJson('/schedules/session', $credentials)->assertOk()->assertJsonPath('faculty.id', 'teacher')
            ->assertJsonPath('registrar', false)->assertJsonMissingPath('access_token');
        $this->getJson('/schedules/terms/'.self::USER.'/editor')->assertUnauthorized();
        $this->deleteJson('/schedules/session')->assertOk()->assertSessionMissing('schedule_faculty');
    }
}
