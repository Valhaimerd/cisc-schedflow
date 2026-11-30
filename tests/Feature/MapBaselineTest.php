<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MapBaselineTest extends TestCase
{
    public function test_explore_uses_the_same_public_map_with_or_without_supabase_configuration(): void
    {
        $this->withoutVite();
        Http::fake();

        foreach (['', 'https://example.invalid'] as $supabaseUrl) {
            config(['schedflow.supabase_url' => $supabaseUrl, 'schedflow.supabase_key' => 'test-key']);

            $response = $this->withSession(['clear_inertia_history' => true])
                ->get('/explore?signin=1&date=2026-11-27')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Explore')
                    ->missing('initialDate')
                    ->missing('publishedBookings')
                    ->missing('openSignIn')
                    ->missing('account')
                    ->missing('profile')
                    ->missing('staff')
                    ->missing('administration')
                    ->missing('assignments'));

            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control', ''));
        }

        Http::assertNothingSent();
    }

    public function test_legacy_staff_link_opens_the_map_and_actions_are_absent(): void
    {
        $this->get('/staff')->assertRedirect('/explore');

        foreach ([
            'login', 'logout', 'account/profile', 'account/password',
            'bookings/save', 'bookings/publish', 'setup/term', 'setup/section', 'setup/instructor',
        ] as $path) {
            $this->post('/actions/'.$path)->assertNotFound();
        }
    }

    public function test_map_is_the_home_page_and_welcome_and_health_are_available(): void
    {
        $this->withoutVite();
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Explore'));
        $this->get('/welcome')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Welcome'));
        $this->get('/welcome.html')->assertRedirect('/welcome');
        $this->get('/up')->assertOk();
    }
}
