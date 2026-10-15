<?php

namespace Tests\Feature\Lecturer;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimTrackRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function makeLecturer(): User
    {
        return User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'CS']);
    }

    protected function makeClaim(User $lecturer, string $status, array $overrides = []): Claim
    {
        return Claim::create(array_merge([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $status,
            'reference' => $status === 'draft' ? null : 'CLM-2026-08-'.random_int(1000, 9999),
            'submitted_at' => $status === 'draft' ? null : now(),
        ], $overrides));
    }

    public function test_it_redirects_straight_to_the_single_active_claim(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeClaim($lecturer, 'hod_approved');

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.track'));

        $response->assertRedirect(route('lecturer.claims.show', $claim));
    }

    public function test_it_redirects_straight_to_the_single_past_claim(): void
    {
        $lecturer = $this->makeLecturer();
        $claim = $this->makeClaim($lecturer, 'rejected');

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.track'));

        $response->assertRedirect(route('lecturer.claims.show', $claim));
    }

    public function test_it_shows_a_picker_when_there_are_several_active_claims(): void
    {
        $lecturer = $this->makeLecturer();
        $claimA = $this->makeClaim($lecturer, 'submitted', ['period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'period_label' => 'July 2026']);
        $claimB = $this->makeClaim($lecturer, 'dean_approved');

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.track'));

        $response->assertOk();
        $response->assertSee($claimA->reference);
        $response->assertSee($claimB->reference);
        $response->assertSee(route('lecturer.claims.show', $claimA), false);
        $response->assertSee(route('lecturer.claims.show', $claimB), false);
    }

    /**
     * The bug this was written for: a lecturer with one paid and one
     * rejected claim, neither "active", used to be redirected straight to
     * whichever was most recent with no way to reach the other one.
     */
    public function test_it_shows_a_picker_when_there_are_only_past_claims(): void
    {
        $lecturer = $this->makeLecturer();
        $rejected = $this->makeClaim($lecturer, 'rejected', ['submitted_at' => now()->subDays(10), 'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'period_label' => 'July 2026']);
        $paid = $this->makeClaim($lecturer, 'paid', ['submitted_at' => now()->subDay(), 'paid_at' => now()]);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.track'));

        $response->assertOk();
        $response->assertSee($rejected->reference);
        $response->assertSee($paid->reference);
        $response->assertSee(route('lecturer.claims.show', $rejected), false);
        $response->assertSee(route('lecturer.claims.show', $paid), false);
        $response->assertSee('Returned for changes');
        $response->assertSee('Paid');
    }

    public function test_the_picker_lists_active_claims_before_past_ones_regardless_of_recency(): void
    {
        $lecturer = $this->makeLecturer();
        $active = $this->makeClaim($lecturer, 'submitted', ['submitted_at' => now()->subDays(5)]);
        $past = $this->makeClaim($lecturer, 'paid', ['submitted_at' => now(), 'paid_at' => now()]);

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.track'));

        $response->assertOk();
        $response->assertSeeInOrder([$active->reference, $past->reference]);
    }

    public function test_it_shows_an_empty_state_with_a_new_claim_link_when_there_are_no_claims_at_all(): void
    {
        $lecturer = $this->makeLecturer();

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.track'));

        $response->assertOk();
        $response->assertSee("You don't have a claim to track yet", false);
        $response->assertSee(route('lecturer.claims.create'), false);
    }

    public function test_a_draft_claim_alone_is_treated_as_no_claims_to_track(): void
    {
        $lecturer = $this->makeLecturer();
        $this->makeClaim($lecturer, 'draft');

        $response = $this->actingAs($lecturer)->get(route('lecturer.claims.track'));

        $response->assertOk();
        $response->assertSee("You don't have a claim to track yet", false);
    }
}
