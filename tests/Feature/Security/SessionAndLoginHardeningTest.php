<?php

namespace Tests\Feature\Security;

use App\Enums\ApprovalDecision;
use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\User;
use App\Services\ClaimDecisionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Login lockout, password reset, session policy and the rejection comment.
 */
class SessionAndLoginHardeningTest extends TestCase
{
    use RefreshDatabase;

    // Login lockout

    public function test_five_failed_logins_lock_the_account_with_a_clear_message(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        // Even the correct password is refused while locked out.
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->get('email')[0]);
        $this->assertGuest();
    }

    public function test_the_fifth_failure_still_shows_the_ordinary_message_and_another_address_is_unaffected(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        foreach (range(1, 4) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->assertStringNotContainsString('Too many', session('errors')->get('email')[0]);

        $this->post('/login', ['email' => $other->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($other);
    }

    // Password reset

    public function test_forgot_password_is_throttled_to_five_a_minute_per_ip(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        foreach (range(1, 5) as $i) {
            $this->post('/forgot-password', ['email' => $user->email])->assertStatus(302);
        }

        $this->post('/forgot-password', ['email' => $user->email])->assertStatus(429);
        $this->post('/forgot-password', ['email' => 'someone.else@example.com'])->assertStatus(429);
    }

    public function test_resetting_a_password_signs_the_user_out_everywhere_on_the_database_driver(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $other = User::factory()->create();

        foreach (['sess-a', 'sess-b'] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);
        }
        DB::table('sessions')->insert(['id' => 'sess-other', 'user_id' => $other->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);

        $token = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'a-new-Password-123', 'password_confirmation' => 'a-new-Password-123',
        ])->assertRedirect(route('login'));

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());
    }

    public function test_with_another_session_driver_the_reset_leaves_the_sessions_table_alone(): void
    {
        config(['session.driver' => 'array']);
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'sess-a', 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);

        $token = Password::createToken($user);
        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'a-new-Password-123', 'password_confirmation' => 'a-new-Password-123',
        ])->assertRedirect(route('login'));

        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->count());
    }

    // Session policy

    public function test_the_session_defaults_are_sixty_minutes_and_encrypted(): void
    {
        // The defaults in config/session.php, which an environment value may
        // override on a server, so they are checked in the file itself.
        $file = file_get_contents(config_path('session.php'));

        $this->assertStringContainsString("env('SESSION_LIFETIME', 60)", $file);
        $this->assertStringContainsString("env('SESSION_ENCRYPT', true)", $file);
    }

    public function test_the_login_page_has_no_remember_me_option(): void
    {
        $this->get('/login')->assertOk()
            ->assertDontSee('Remember me')
            ->assertDontSee('name="remember"', false);
    }

    public function test_a_posted_remember_flag_is_ignored(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);

        $recaller = collect($response->headers->getCookies())
            ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
        $this->assertNull($recaller, 'no remember-me cookie is issued');
    }

    public function test_an_expired_session_lands_on_login_with_the_inactivity_message(): void
    {
        $user = User::factory()->create(['role' => UserRole::Lecturer]);

        // Signed in earlier (the marker is there), but the session is gone.
        $response = $this->withCookie('signed_in', '1')->get(route('lecturer.dashboard'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', 'You were signed out due to inactivity. Please sign in again.');

        $this->get('/login')->assertSee('You were signed out due to inactivity');
    }

    public function test_a_visitor_who_was_never_signed_in_sees_no_inactivity_message(): void
    {
        $response = $this->get(route('lecturer.dashboard'));

        $response->assertRedirect(route('login'));
        $response->assertSessionMissing('status');
    }

    public function test_signing_out_clears_the_marker_so_it_is_not_reported_as_inactivity(): void
    {
        $user = User::factory()->create();

        $login = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertNotNull(collect($login->headers->getCookies())->first(fn ($c) => $c->getName() === 'signed_in'));

        $logout = $this->actingAs($user)->post('/logout');
        $cookie = collect($logout->headers->getCookies())->first(fn ($c) => $c->getName() === 'signed_in');

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->getExpiresTime() < time(), 'the marker is expired at sign-out');
    }

    // Rejection comment, at service level

    protected function pendingHodClaim(): array
    {
        Department::firstOrCreate(['code' => 'CS'], ['id' => 1, 'name' => 'Computer Science', 'school_code' => 'SCI']);
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CS']);
        $hod = User::factory()->create(['role' => UserRole::Hod, 'department_code' => 'CS']);

        $claim = Claim::create(['lecturer_id' => $lecturer->id, 'period_type' => 'monthly', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'status' => 'draft']);
        Claim::whereKey($claim->id)->update(['status' => 'submitted', 'reference' => 'CLM-2026-10-0001', 'submitted_at' => now(), 'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000]);
        ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Hod, 'decision' => null]);

        return [$claim->fresh(), $hod];
    }

    public function test_the_service_refuses_a_blank_rejection_comment(): void
    {
        [$claim, $hod] = $this->pendingHodClaim();

        foreach (['', '   ', "\n\t "] as $blank) {
            try {
                app(ClaimDecisionService::class)->reject($claim, $hod, ApprovalStage::Hod, $blank);
                $this->fail('A blank comment was accepted.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('comment', $e->errors());
            }
        }

        $this->assertSame('submitted', $claim->fresh()->status->value);
    }

    public function test_the_service_refuses_an_over_long_comment_and_stores_a_trimmed_one(): void
    {
        [$claim, $hod] = $this->pendingHodClaim();

        try {
            app(ClaimDecisionService::class)->reject($claim, $hod, ApprovalStage::Hod, str_repeat('a', 2001));
            $this->fail('An over-long comment was accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('comment', $e->errors());
        }

        app(ClaimDecisionService::class)->reject($claim, $hod, ApprovalStage::Hod, "  Week 2 dates are wrong.  \n");

        $approval = ClaimApproval::where('claim_id', $claim->id)->where('stage', ApprovalStage::Hod)->first();
        $this->assertSame('rejected', $claim->fresh()->status->value);
        $this->assertSame('Week 2 dates are wrong.', $approval->comment);
        $this->assertSame(ApprovalDecision::Rejected, $approval->decision);
    }
}
