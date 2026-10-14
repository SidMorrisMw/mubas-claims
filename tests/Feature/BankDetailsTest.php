<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\User;
use App\Services\ClaimDocumentBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class BankDetailsTest extends TestCase
{
    use RefreshDatabase;

    private const NOTICE = 'Add your bank details so you can submit claims and get paid.';

    private const BANK = [
        'bank_name' => 'National Bank of Malawi',
        'bank_branch' => 'Chichiri',
        'account_number' => '1234567890',
        'account_holder_name' => 'Grace Phiri',
    ];

    private const NO_BANK = [
        'bank_name' => null,
        'bank_branch' => null,
        'account_number' => null,
        'account_holder_name' => null,
    ];

    protected function makeLecturer(bool $withBank): User
    {
        return User::factory()->create(array_merge([
            'role' => UserRole::Lecturer,
            'qualification' => 'Bachelors',
        ], $withBank ? self::BANK : self::NO_BANK));
    }

    protected function makeDraft(User $lecturer): Claim
    {
        if (! HourlyRate::where('qualification', 'Bachelors')->exists()) {
            HourlyRate::create([
                'qualification' => 'Bachelors',
                'rate_per_hour' => 8000,
                'effective_from' => '2025-01-01',
                'created_by' => User::factory()->admin()->create()->id,
            ]);
        }

        return Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'draft',
        ]);
    }

    protected function makeSubmittedClaim(User $lecturer): Claim
    {
        return Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => 'submitted',
            'qualification_snapshot' => 'Bachelors',
            'rate_snapshot' => 8000,
            'bank_name_snapshot' => 'Snapshot Bank',
            'bank_branch_snapshot' => 'Snapshot Branch',
            'account_number_snapshot' => '5550001111',
            'account_holder_name_snapshot' => 'Snapshot Holder',
            'total_hours' => 10,
            'total_amount' => 80000,
            'reference' => 'CLM-2026-08-4821',
            'submitted_at' => now(),
        ]);
    }

    public function test_the_dashboard_notice_shows_without_bank_details_and_links_to_the_bank_card(): void
    {
        Http::fake();
        $lecturer = $this->makeLecturer(withBank: false);

        $response = $this->actingAs($lecturer)->get(route('lecturer.dashboard'));

        $response->assertOk();
        $response->assertSee(self::NOTICE);
        $response->assertSee(route('profile.edit').'#bank-details', false);
    }

    public function test_the_dashboard_notice_is_hidden_with_bank_details(): void
    {
        Http::fake();
        $lecturer = $this->makeLecturer(withBank: true);

        $this->actingAs($lecturer)->get(route('lecturer.dashboard'))
            ->assertOk()
            ->assertDontSee(self::NOTICE);
    }

    public function test_a_lecturer_who_accepted_an_invite_sees_the_notice_right_after_login(): void
    {
        Http::fake();
        $lecturer = User::factory()->create(array_merge([
            'role' => UserRole::Lecturer,
            'qualification' => 'Bachelors',
            'invite_token' => 'invite-token-123',
            'invited_at' => now(),
        ], self::NO_BANK));

        $this->post(route('invite.accept.store', $lecturer), [
            'token' => 'invite-token-123',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
        ])->assertRedirect(route('lecturer.dashboard'));

        $this->get(route('lecturer.dashboard'))
            ->assertOk()
            ->assertSee(self::NOTICE);
    }

    public function test_the_notice_goes_away_once_bank_details_are_saved(): void
    {
        Http::fake();
        $lecturer = $this->makeLecturer(withBank: false);

        $this->actingAs($lecturer)->patch(route('profile.bankDetails.update'), self::BANK)
            ->assertSessionHasNoErrors();

        $this->get(route('lecturer.dashboard'))->assertOk()->assertDontSee(self::NOTICE);
    }

    public function test_submission_is_blocked_without_bank_details_with_a_link_to_the_bank_card(): void
    {
        $lecturer = $this->makeLecturer(withBank: false);
        $claim = $this->makeDraft($lecturer);

        $response = $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim));

        $response->assertRedirect(route('lecturer.claims.summary', $claim));
        $response->assertSessionHas('submission_error');
        $response->assertSessionHas('submission_error_action', fn (array $a) => $a['url'] === route('profile.edit').'#bank-details');
        $this->assertStringNotContainsString('—', session('submission_error'));

        $claim->refresh();
        $this->assertSame('draft', $claim->status->value);
        $this->assertNull($claim->bank_name_snapshot);
    }

    public function test_the_summary_page_links_to_the_bank_card_when_details_are_missing(): void
    {
        $lecturer = $this->makeLecturer(withBank: false);
        $claim = $this->makeDraft($lecturer);

        $this->actingAs($lecturer)->get(route('lecturer.claims.summary', $claim))
            ->assertOk()
            ->assertSee(route('profile.edit').'#bank-details', false);
    }

    public function test_submission_works_with_bank_details_and_the_snapshot_stays_frozen(): void
    {
        $lecturer = $this->makeLecturer(withBank: true);
        $claim = $this->makeDraft($lecturer);
        $claim->sessions()->create([
            'source' => 'manual', 'activity_type' => 'other', 'hours' => 1,
            'description' => 'Committee work', 'confirmed' => true,
        ]);

        $this->actingAs($lecturer)->post(route('lecturer.claims.submit', $claim))
            ->assertRedirect(route('lecturer.dashboard'));

        $claim->refresh();
        $this->assertSame('submitted', $claim->status->value);
        $this->assertSame('National Bank of Malawi', $claim->bank_name_snapshot);
        $this->assertSame('Chichiri', $claim->bank_branch_snapshot);
        $this->assertSame('1234567890', $claim->account_number_snapshot);
        $this->assertSame('Grace Phiri', $claim->account_holder_name_snapshot);

        // A later change to the lecturer's details never reaches the claim.
        $this->patch(route('profile.bankDetails.update'), [
            'bank_name' => 'Another Bank',
            'bank_branch' => 'Elsewhere',
            'account_number' => '999',
            'account_holder_name' => 'Someone Else',
        ])->assertSessionHasNoErrors();

        $claim->refresh();
        $this->assertSame('National Bank of Malawi', $claim->bank_name_snapshot);
        $this->assertSame('1234567890', $claim->account_number_snapshot);
    }

    public function test_the_bank_card_is_shown_to_lecturers_only(): void
    {
        $lecturer = $this->makeLecturer(withBank: true);
        $this->actingAs($lecturer)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('id="bank-details"', false);

        foreach ([
            User::factory()->create(['role' => UserRole::Hod]),
            User::factory()->create(['role' => UserRole::Dean]),
            User::factory()->create(['role' => UserRole::Finance]),
            User::factory()->admin()->create(),
        ] as $user) {
            $this->actingAs($user)->get(route('profile.edit'))
                ->assertOk()
                ->assertDontSee('id="bank-details"', false);
        }
    }

    public function test_a_direct_patch_from_a_non_lecturer_is_forbidden_and_stores_nothing(): void
    {
        foreach ([
            User::factory()->create(array_merge(['role' => UserRole::Hod], self::NO_BANK)),
            User::factory()->create(array_merge(['role' => UserRole::Dean], self::NO_BANK)),
            User::factory()->create(array_merge(['role' => UserRole::Finance], self::NO_BANK)),
            User::factory()->admin()->create(self::NO_BANK),
        ] as $user) {
            $this->actingAs($user)->patch(route('profile.bankDetails.update'), self::BANK)->assertForbidden();

            $user->refresh();
            $this->assertNull($user->bank_name);
            $this->assertNull($user->account_number);
            $this->assertFalse($user->hasBankDetails());
        }
    }

    public function test_letters_in_the_account_number_are_rejected_on_the_profile_form(): void
    {
        $lecturer = $this->makeLecturer(withBank: false);

        $response = $this->actingAs($lecturer)->patch(route('profile.bankDetails.update'), array_merge(self::BANK, [
            'account_number' => '12AB567890',
        ]));

        $response->assertSessionHasErrors('account_number', null, 'bankDetails');
        $this->assertNull($lecturer->refresh()->account_number);
    }

    public function test_finance_still_sees_the_bank_snapshot_on_a_claim(): void
    {
        $claim = $this->makeSubmittedClaim($this->makeLecturer(withBank: false));
        $claim->update(['status' => 'dean_approved']);
        $finance = User::factory()->create(['role' => UserRole::Finance]);

        $this->actingAs($finance)->get(route('finance.approvals.show', $claim))
            ->assertOk()
            ->assertSee('Snapshot Bank')
            ->assertSee('Snapshot Branch')
            ->assertSee('5550001111');
    }

    public function test_the_pdf_still_shows_the_bank_snapshot(): void
    {
        // The lecturer has no live bank details, only the claim's snapshot.
        $claim = $this->makeSubmittedClaim($this->makeLecturer(withBank: false));

        $html = view('documents.claim-form', ['data' => app(ClaimDocumentBuilder::class)->build($claim)])->render();

        $this->assertStringContainsString('Snapshot Bank', $html);
        $this->assertStringContainsString('5550001111', $html);
    }
}
