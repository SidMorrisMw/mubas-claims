<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_login_screen_has_the_instructions_modal_with_all_five_sections(): void
    {
        $response = $this->get('/login')->assertOk();

        $response->assertSee('id="loginInstructionsModal"', false);
        $response->assertSee('role="dialog"', false);
        $response->assertSee('aria-modal="true"', false);
        $response->assertSee('Login Instructions');
        $response->assertSee('Read Login Instructions Here');

        foreach ([
            'First time signing in',
            'Lecturers',
            'Heads of Department, Deans and Finance',
            'Forgot your password',
            'Need help',
        ] as $heading) {
            $response->assertSee($heading);
        }
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('lecturer.dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect(route('login', absolute: false));
    }

    /**
     * There's no public landing page for this app — a signed-out visitor
     * hitting '/' (whether by typing the bare domain, or bouncing off the
     * '/' fallback the guest middleware uses after logout) goes straight
     * to login, not a generic splash page.
     */
    public function test_a_guest_visiting_the_root_url_is_sent_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('login', absolute: false));
    }

    /**
     * A signed-in user hitting '/' goes to their own role's dashboard, not
     * back to login — redirecting to login() unconditionally here would
     * loop, since the framework's guest middleware bounces an authenticated
     * user away from /login to '/' when it has nothing better to prefer.
     */
    public function test_an_authenticated_lecturer_visiting_the_root_url_is_sent_to_their_dashboard(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/');

        $response->assertRedirect(route('lecturer.dashboard', absolute: false));
    }
}
