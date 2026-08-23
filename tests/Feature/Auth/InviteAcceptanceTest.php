<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class InviteAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected function makeLecturerWithInvite(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => UserRole::Lecturer,
            'qualification' => 'Bachelors',
            'invite_token' => 'token-'.Str::random(20),
            'invited_at' => now(),
        ], $overrides));
    }

    protected function acceptUrlFor(User $lecturer, ?\DateTimeInterface $expiresAt = null): string
    {
        return URL::temporarySignedRoute(
            'invite.accept',
            $expiresAt ?? now()->addDays(User::INVITE_EXPIRY_DAYS),
            ['lecturer' => $lecturer->id, 'token' => $lecturer->invite_token],
        );
    }

    protected function validAcceptancePayload(array $overrides = []): array
    {
        return array_merge([
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
            'bank_name' => 'National Bank of Malawi',
            'bank_branch' => 'Chichiri',
            'account_number' => '1234567890',
            'account_holder_name' => 'Grace Phiri',
        ], $overrides);
    }

    public function test_a_guest_can_view_the_accept_form_without_a_server_error(): void
    {
        $lecturer = $this->makeLecturerWithInvite(['name' => 'Grace Phiri']);

        $response = $this->get($this->acceptUrlFor($lecturer));

        $response->assertOk();
        $response->assertSee('Grace Phiri');
        $response->assertSee('Bank name');
    }

    public function test_accepting_sets_password_and_bank_details_but_never_qualification(): void
    {
        $lecturer = $this->makeLecturerWithInvite(['qualification' => 'Bachelors']);
        $token = $lecturer->invite_token;

        $response = $this->post(route('invite.accept.store', $lecturer), array_merge(
            $this->validAcceptancePayload(),
            ['token' => $token, 'qualification' => 'PhD'] // a sneaky attempt to self-upgrade
        ));

        $response->assertRedirect(route('lecturer.dashboard'));

        $lecturer->refresh();
        $this->assertTrue(Hash::check('a-strong-password', $lecturer->password));
        $this->assertSame('National Bank of Malawi', $lecturer->bank_name);
        $this->assertSame('Chichiri', $lecturer->bank_branch);
        $this->assertSame('1234567890', $lecturer->account_number);
        $this->assertSame('Grace Phiri', $lecturer->account_holder_name);
        $this->assertNotNull($lecturer->invite_accepted_at);

        // Untouched — set by the HOD at onboarding, never by the lecturer.
        $this->assertSame('Bachelors', $lecturer->qualification->value);
    }

    public function test_accepting_logs_the_lecturer_in(): void
    {
        $lecturer = $this->makeLecturerWithInvite();

        $this->post(route('invite.accept.store', $lecturer), array_merge(
            $this->validAcceptancePayload(),
            ['token' => $lecturer->invite_token]
        ));

        $this->assertTrue(Auth::check());
        $this->assertSame($lecturer->id, Auth::id());
    }

    public function test_the_password_and_bank_details_are_required(): void
    {
        $lecturer = $this->makeLecturerWithInvite();

        $response = $this->post(route('invite.accept.store', $lecturer), [
            'token' => $lecturer->invite_token,
        ]);

        $response->assertSessionHasErrors(['password', 'bank_name', 'bank_branch', 'account_number', 'account_holder_name']);
        $this->assertFalse(Auth::check());
    }

    public function test_an_expired_link_shows_a_helpful_message_not_a_raw_signature_error(): void
    {
        $lecturer = $this->makeLecturerWithInvite(['invited_at' => now()->subDays(10)]);

        // Signed 8 days ago with a 7-day lifetime — the URL's own
        // signature has expired, not just the invite_token comparison.
        $url = $this->acceptUrlFor($lecturer, now()->subDay());

        $response = $this->get($url);

        $response->assertForbidden();
        $response->assertSee("isn't available anymore", false);
        $response->assertDontSee('InvalidSignatureException', false);
        $response->assertDontSee('Whoops', false);
    }

    public function test_resending_invalidates_the_previously_issued_link(): void
    {
        $lecturer = $this->makeLecturerWithInvite();
        $originalUrl = $this->acceptUrlFor($lecturer);

        // Simulates what LecturerOnboardingService::resendInvite() does —
        // a fresh token, well within the original link's own 7-day window.
        $lecturer->forceFill(['invite_token' => 'a-brand-new-token', 'invited_at' => now()])->save();

        $response = $this->get($originalUrl);

        $response->assertOk();
        $response->assertSee("isn't available anymore", false);
        $response->assertDontSee('Bank name');
    }

    public function test_a_link_that_has_already_been_accepted_cannot_be_used_again(): void
    {
        $lecturer = $this->makeLecturerWithInvite();
        $url = $this->acceptUrlFor($lecturer);

        $this->post(route('invite.accept.store', $lecturer), array_merge(
            $this->validAcceptancePayload(),
            ['token' => $lecturer->invite_token]
        ));

        Auth::logout();

        $response = $this->get($url);

        $response->assertOk();
        $response->assertSee("isn't available anymore", false);
    }
}
