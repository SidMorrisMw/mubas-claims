<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\HourlyRate;
use App\Models\Semester;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Services\PublicHolidayCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['holidays.list' => []]);
    }

    protected function claimFor(User $lecturer, string $status): Claim
    {
        return Claim::create([
            'lecturer_id' => $lecturer->id,
            'period_type' => 'monthly',
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'period_label' => 'August 2026',
            'status' => $status,
        ]);
    }

    public function test_an_empty_database_renders_zeros_and_needs_attention(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Needs attention');
        $response->assertSee('None active');
        $response->assertSee('None set');
        $response->assertSee('No lecturers yet');
        $response->assertDontSee('MWK');

        $data = app(AdminDashboardService::class)->build();
        $this->assertSame(0, array_sum($data['claims']));
        $this->assertSame(0, array_sum($data['users']));
        $this->assertSame(0, $data['pendingInvites']);
        $this->assertCount(6, $data['claims']);
        $this->assertSame(['Lecturer', 'Head of Department', 'Dean', 'Finance'], array_keys($data['users']));
    }

    public function test_the_admin_sees_correct_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $lecturers = User::factory()->count(3)->create(['role' => UserRole::Lecturer, 'qualification' => 'Bachelors']);
        User::factory()->create(['role' => UserRole::Hod]);
        User::factory()->create(['role' => UserRole::Dean]);
        User::factory()->count(2)->create(['role' => UserRole::Finance]);

        // One invited lecturer who has not accepted, one who has.
        $lecturers[0]->forceFill(['invited_at' => now(), 'invite_accepted_at' => null])->save();
        $lecturers[1]->forceFill(['invited_at' => now(), 'invite_accepted_at' => now()])->save();

        $this->claimFor($lecturers[0], 'draft');
        $this->claimFor($lecturers[1], 'draft');
        $this->claimFor($lecturers[2], 'paid');

        $data = app(AdminDashboardService::class)->build();

        $this->assertSame(3, $data['users']['Lecturer']);
        $this->assertSame(1, $data['users']['Head of Department']);
        $this->assertSame(1, $data['users']['Dean']);
        $this->assertSame(2, $data['users']['Finance']);
        $this->assertSame(1, $data['pendingInvites']);
        $this->assertSame(2, $data['claims']['Draft']);
        $this->assertSame(1, $data['claims']['Paid']);
        $this->assertSame(0, $data['claims']['Rejected']);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Claims by status')
            ->assertSee('Invites not accepted');
    }

    public function test_setup_health_reflects_the_semester_rates_and_holiday(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['role' => UserRole::Lecturer, 'qualification' => 'PhD']);
        User::factory()->create(['role' => UserRole::Lecturer, 'qualification' => 'Bachelors']);

        Semester::create([
            'external_id' => 3,
            'name' => 'Semester , 2025/2026',
            'start_date' => '2025-08-01',
            'end_date' => '2026-12-15',
            'status' => 'active',
        ]);

        HourlyRate::create([
            'qualification' => 'Bachelors',
            'rate_per_hour' => 8000,
            'effective_from' => '2025-01-01',
            'created_by' => $admin->id,
        ]);

        app(PublicHolidayCalendar::class)->add('Independence Day', now()->addDays(10)->toDateString());

        $health = collect(app(AdminDashboardService::class)->build()['health'])->keyBy('label');

        $this->assertTrue($health['Current semester']['ok']);
        $this->assertSame('Semester 2025/2026', $health['Current semester']['detail']);

        // A PhD lecturer exists but has no PhD rate.
        $this->assertFalse($health['Hourly rates']['ok']);
        $this->assertSame('Missing: PhD', $health['Hourly rates']['detail']);

        $this->assertTrue($health['Next public holiday']['ok']);
        $this->assertStringContainsString('Independence Day', $health['Next public holiday']['detail']);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Missing: PhD')
            ->assertSee(route('admin.rates.index'), false);
    }

    public function test_a_past_holiday_does_not_count_as_upcoming(): void
    {
        app(PublicHolidayCalendar::class)->add('Old holiday', now()->subDays(5)->toDateString());

        $health = collect(app(AdminDashboardService::class)->build()['health'])->keyBy('label');

        $this->assertFalse($health['Next public holiday']['ok']);
        $this->assertSame('None set', $health['Next public holiday']['detail']);
    }

    public function test_every_other_role_gets_403(): void
    {
        foreach ([UserRole::Lecturer, UserRole::Hod, UserRole::Dean, UserRole::Finance] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
        }
    }

    public function test_a_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_the_page_shows_no_bank_or_signature_data(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create([
            'role' => UserRole::Lecturer,
            'bank_name' => 'Secret Bank Ltd',
            'account_number' => '7777777777',
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Secret Bank Ltd')
            ->assertDontSee('7777777777')
            ->assertDontSee('signature', false);
    }
}
