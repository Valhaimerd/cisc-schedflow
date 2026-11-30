<?php

namespace Tests\Feature\Scheduling;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RegistrarAccessTest extends TestCase
{
    public function test_only_the_verified_registrar_can_establish_a_staff_session(): void
    {
        $id = 'a6731091-5853-44f0-95dc-ad570dae3eb1';
        config([
            'scheduling.enabled' => true,
            'scheduling.registrar_id' => $id,
            'scheduling.supabase_url' => 'https://example.test',
            'scheduling.supabase_key' => 'test-key',
        ]);
        $user = ['id' => $id, 'email' => 'registrar1@cisc.schedflow'];
        Http::preventStrayRequests();
        Http::fakeSequence()
            ->push(['user' => $user, 'expires_in' => 3600])
            ->push(['user' => $user + ['email_confirmed_at' => '2026-11-30T00:00:00Z'], 'expires_in' => 3600, 'access_token' => 'private-token']);

        $this->postJson('/schedules/session', ['email' => 'faculty1@cisc.schedflow', 'password' => 'fixture-password'])->assertUnauthorized();
        Http::assertNothingSent();

        $credentials = ['email' => $user['email'], 'password' => 'fixture-password'];
        $this->postJson('/schedules/session', $credentials)->assertUnauthorized()->assertSessionMissing('schedule_registrar');
        $this->postJson('/schedules/session', $credentials)->assertOk()->assertJsonPath('registrar', true)
            ->assertJsonMissingPath('access_token')->assertSessionHas('schedule_registrar.id', $id)
            ->assertSessionMissing('schedule_registrar.access_token');
        $this->deleteJson('/schedules/session')->assertOk()->assertJsonPath('registrar', false)->assertSessionMissing('schedule_registrar');
    }
}
