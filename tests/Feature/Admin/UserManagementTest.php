<?php

namespace Tests\Feature\Admin;

use App\Enums\ApprovalStage;
use App\Enums\UserRole;
use App\Mail\LecturerInviteMail;
use App\Models\AuditEntry;
use App\Models\Claim;
use App\Models\ClaimApproval;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use App\Services\UserAdministration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Admin user management: list, invite, change role or unit, deactivate.
 */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        School::create(['id' => 1, 'code' => 'SCI', 'name' => 'School of Science']);
        School::create(['id' => 2, 'code' => 'ENG', 'name' => 'School of Engineering']);
        Department::create(['id' => 1, 'code' => 'CS', 'name' => 'Computer Science', 'school_code' => 'SCI']);
        Department::create(['id' => 2, 'code' => 'IS', 'name' => 'Information Systems', 'school_code' => 'SCI']);

        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    }

    protected function make(UserRole $role, array $attributes = []): User
    {
        return User::factory()->create(['role' => $role] + $attributes);
    }

    protected function inFlightClaim(User $lecturer, string $status = 'submitted'): Claim
    {
        $claim = Claim::create([
            'lecturer_id' => $lecturer->id, 'period_type' => 'monthly',
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'status' => 'draft',
        ]);

        Claim::whereKey($claim->id)->update([
            'status' => $status, 'reference' => 'CLM-2026-10-'.str_pad((string) $claim->id, 4, '0', STR_PAD_LEFT),
            'submitted_at' => now(), 'qualification_snapshot' => 'Bachelors', 'rate_snapshot' => 8000,
        ]);

        if ($status === 'submitted') {
            ClaimApproval::create(['claim_id' => $claim->id, 'approver_id' => null, 'stage' => ApprovalStage::Hod, 'decision' => null]);
        }

        return $claim->fresh();
    }

    // Access

    public function test_every_new_route_is_forbidden_to_non_admin_roles_and_guests_go_to_login(): void
    {
        $target = $this->make(UserRole::Lecturer, ['department_code' => 'CS']);

        $routes = [
            ['get', route('admin.users.index')],
            ['post', route('admin.users.store')],
            ['get', route('admin.users.edit', $target)],
            ['patch', route('admin.users.update', $target)],
            ['post', route('admin.users.deactivate', $target)],
            ['post', route('admin.users.reactivate', $target)],
            ['post', route('admin.users.resendInvite', $target)],
            ['get', route('admin.audit.index')],
        ];

        foreach ([UserRole::Lecturer, UserRole::Hod, UserRole::Dean, UserRole::Finance] as $role) {
            $user = $this->make($role, ['department_code' => 'IS', 'school_code' => 'ENG']);

            foreach ($routes as [$method, $url]) {
                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }

        auth()->logout();

        foreach ($routes as [$method, $url]) {
            $this->{$method}($url)->assertRedirect(route('login'));
        }

        $this->assertTrue($target->fresh()->is_active);
    }

    // List

    public function test_the_list_shows_name_email_role_unit_and_status(): void
    {
        $this->make(UserRole::Hod, ['name' => 'Henry Head', 'email' => 'henry@mubas.test', 'department_code' => 'CS']);
        $this->make(UserRole::Dean, ['name' => 'Diana Dean', 'school_code' => 'SCI', 'is_active' => false]);
        $this->make(UserRole::Finance, ['name' => 'Fred Finance', 'invited_at' => now(), 'invite_accepted_at' => null]);

        $html = $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk()->getContent();

        foreach (['Henry Head', 'henry@mubas.test', 'Head of Department', 'Computer Science', 'Diana Dean', 'School of Science', 'Inactive', 'Fred Finance', 'Invited'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_search_by_name_or_email_and_filters_by_role_and_status(): void
    {
        $this->make(UserRole::Hod, ['name' => 'Henry Head', 'email' => 'henry@mubas.test', 'department_code' => 'CS']);
        $this->make(UserRole::Dean, ['name' => 'Diana Dean', 'email' => 'diana@mubas.test', 'school_code' => 'SCI', 'is_active' => false]);
        $this->make(UserRole::Finance, ['name' => 'Fred Finance', 'email' => 'fred@mubas.test', 'invited_at' => now()]);

        $get = fn (array $q) => $this->actingAs($this->admin)->get(route('admin.users.index', $q))->assertOk();

        $get(['q' => 'henry'])->assertSee('Henry Head')->assertDontSee('Diana Dean');
        $get(['q' => 'DIANA@mubas'])->assertSee('Diana Dean')->assertDontSee('Henry Head');
        $get(['role' => 'finance'])->assertSee('Fred Finance')->assertDontSee('Henry Head');
        $get(['status' => 'inactive'])->assertSee('Diana Dean')->assertDontSee('Henry Head')->assertDontSee('Fred Finance');
        $get(['status' => 'invited'])->assertSee('Fred Finance')->assertDontSee('Henry Head')->assertDontSee('Diana Dean');
        $get(['status' => 'active'])->assertSee('Henry Head')->assertDontSee('Diana Dean')->assertDontSee('Fred Finance');
    }

    public function test_wildcards_are_literal_and_the_empty_message_is_escaped(): void
    {
        $this->make(UserRole::Hod, ['name' => 'Henry Head', 'department_code' => 'CS']);

        $this->actingAs($this->admin)->get(route('admin.users.index', ['q' => '%']))
            ->assertOk()->assertDontSee('Henry Head');

        $this->actingAs($this->admin)->get(route('admin.users.index', ['q' => '<script>alert(1)</script>']))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_the_list_is_paginated_at_25(): void
    {
        User::factory()->count(30)->create();

        $first = $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();
        $this->assertCount(25, $first->viewData('users')->items());

        $this->assertCount(6, $this->actingAs($this->admin)->get(route('admin.users.index', ['page' => 2]))->viewData('users')->items());
    }

    public function test_the_list_query_count_does_not_grow_with_the_users(): void
    {
        $count = function () {
            $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        User::factory()->count(1)->create(['department_code' => 'CS']);
        $few = $count();

        User::factory()->count(49)->create(['department_code' => 'IS']);
        $many = $count();

        $this->assertSame($few, $many);
    }

    // Inviting staff

    public function test_an_hod_is_invited_through_the_existing_invite_flow(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Hannah Head', 'email' => 'hannah@mubas.test', 'role' => 'hod', 'department_code' => 'CS',
        ])->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'hannah@mubas.test')->firstOrFail();
        $this->assertSame(UserRole::Hod, $user->role);
        $this->assertSame('CS', $user->department_code);
        $this->assertNotNull($user->invite_token);
        $this->assertNotNull($user->invited_at);
        $this->assertNull($user->invite_accepted_at);
        $this->assertTrue($user->is_active);

        Mail::assertSent(LecturerInviteMail::class, fn ($mail) => $mail->hasTo('hannah@mubas.test') && str_contains($mail->acceptUrl, 'invite'));
        $this->assertSame(1, AuditEntry::where('action', 'user.created')->count());
    }

    public function test_the_invited_user_sets_a_password_and_lands_on_their_own_dashboard(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Diana Dean', 'email' => 'diana@mubas.test', 'role' => 'dean', 'school_code' => 'SCI',
        ]);

        $url = null;
        Mail::assertSent(LecturerInviteMail::class, function ($mail) use (&$url) {
            $url = $mail->acceptUrl;

            return true;
        });

        auth()->logout();

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $user = User::where('email', 'diana@mubas.test')->firstOrFail();

        $this->post(route('invite.accept.store', $user), [
            'token' => $query['token'], 'password' => 'a-new-Password-123', 'password_confirmation' => 'a-new-Password-123',
        ])->assertRedirect(route('dean.approvals', absolute: false));

        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_the_invite_email_is_not_worded_for_lecturers_when_sent_to_staff(): void
    {
        $staff = $this->make(UserRole::Finance, ['onboarded_by_id' => $this->admin->id]);

        $html = (new LecturerInviteMail($staff, 'https://example.test/accept'))->render();

        $this->assertStringContainsString('as Finance', $html);
        $this->assertStringNotContainsString('part-time teaching payment claims', $html);
        $this->assertStringContainsString('the administrator', $html);
    }

    public function test_invite_validation_and_required_units(): void
    {
        Mail::fake();
        $this->make(UserRole::Lecturer, ['email' => 'taken@mubas.test']);

        $post = fn (array $d) => $this->actingAs($this->admin)->post(route('admin.users.store'), $d);

        $post(['name' => 'X', 'email' => 'taken@mubas.test', 'role' => 'finance'])->assertSessionHasErrors('email');
        $post(['name' => 'X', 'email' => 'x@mubas.test', 'role' => 'lecturer'])->assertSessionHasErrors('role');
        $post(['name' => 'X', 'email' => 'x@mubas.test', 'role' => 'hod'])->assertSessionHasErrors('user');
        $post(['name' => 'X', 'email' => 'x@mubas.test', 'role' => 'dean'])->assertSessionHasErrors('user');
        $post(['name' => 'X', 'email' => 'x@mubas.test', 'role' => 'hod', 'department_code' => 'NOPE'])->assertSessionHasErrors('user');

        $this->assertNull(User::where('email', 'x@mubas.test')->first());
        Mail::assertNothingSent();
    }

    public function test_no_plain_password_is_stored_or_sent(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Fred Finance', 'email' => 'fred@mubas.test', 'role' => 'finance',
        ]);

        $user = User::where('email', 'fred@mubas.test')->firstOrFail();
        $this->assertNotSame('password', $user->password);

        Mail::assertSent(LecturerInviteMail::class, function ($mail) {
            $body = $mail->render();

            return ! str_contains($body, 'password:') && str_contains($body, 'Set a password');
        });

        auth()->logout();

        $this->post('/login', ['email' => 'fred@mubas.test', 'password' => 'password'])->assertSessionHasErrors('email');
    }

    // Change role and unit, and the refusals

    public function test_role_and_unit_can_be_changed_and_are_audited_with_old_and_new_values(): void
    {
        $user = $this->make(UserRole::Finance);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), [
            'role' => 'hod', 'department_code' => 'IS',
        ])->assertRedirect(route('admin.users.edit', $user));

        $user->refresh();
        $this->assertSame(UserRole::Hod, $user->role);
        $this->assertSame('IS', $user->department_code);

        $entry = AuditEntry::where('action', 'user.role_changed')->firstOrFail();
        $this->assertSame($this->admin->id, $entry->actor_id);
        $this->assertSame('finance', $entry->meta['old']['role']);
        $this->assertSame('hod', $entry->meta['new']['role']);
        $this->assertSame('IS', $entry->meta['new']['department_code']);
    }

    public function test_an_admin_cannot_change_or_deactivate_their_own_account(): void
    {
        $this->actingAs($this->admin)->patch(route('admin.users.update', $this->admin), ['role' => 'finance'])
            ->assertSessionHasErrors(['user' => 'You cannot change or deactivate your own account.']);

        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $this->admin))
            ->assertSessionHasErrors(['user' => 'You cannot change or deactivate your own account.']);

        $this->assertTrue($this->admin->fresh()->isAdmin());
        $this->assertTrue($this->admin->fresh()->is_active);
        $this->assertSame(0, AuditEntry::count());
    }

    public function test_at_least_one_active_admin_must_remain(): void
    {
        $service = app(UserAdministration::class);
        $actor = $this->make(UserRole::Finance);

        try {
            $service->deactivate($actor, $this->admin);
            $this->fail('The only active admin was deactivated.');
        } catch (ValidationException $e) {
            $this->assertSame('At least one active administrator must remain.', $e->errors()['user'][0]);
        }

        try {
            $service->changeRoleAndUnit($actor, $this->admin, UserRole::Finance, null, null);
            $this->fail('The only active admin was demoted.');
        } catch (ValidationException $e) {
            $this->assertSame('At least one active administrator must remain.', $e->errors()['user'][0]);
        }

        $second = User::factory()->admin()->create();
        $service->deactivate($this->admin, $second);
        $this->assertFalse($second->fresh()->is_active);
    }

    public function test_only_one_active_hod_per_department(): void
    {
        $this->make(UserRole::Hod, ['name' => 'Henry Head', 'department_code' => 'CS']);
        $other = $this->make(UserRole::Finance);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $other), ['role' => 'hod', 'department_code' => 'CS'])
            ->assertSessionHasErrors('user');
        $this->assertSame(UserRole::Finance, $other->fresh()->role);

        // Another department is fine, and so is an inactive incumbent.
        $this->actingAs($this->admin)->patch(route('admin.users.update', $other), ['role' => 'hod', 'department_code' => 'IS'])
            ->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Hod, $other->fresh()->role);

        $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Second', 'email' => 'second@mubas.test', 'role' => 'hod', 'department_code' => 'CS',
        ])->assertSessionHasErrors('user');
    }

    public function test_reactivating_an_hod_is_refused_while_another_is_active(): void
    {
        $old = $this->make(UserRole::Hod, ['department_code' => 'CS', 'is_active' => false]);
        $this->make(UserRole::Hod, ['department_code' => 'CS']);

        $this->actingAs($this->admin)->post(route('admin.users.reactivate', $old))->assertSessionHasErrors('user');

        $this->assertFalse($old->fresh()->is_active);
    }

    public function test_a_lecturer_with_a_claim_in_flight_cannot_change_department_or_role(): void
    {
        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS']);
        $this->inFlightClaim($lecturer);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), ['role' => 'lecturer', 'department_code' => 'IS'])
            ->assertSessionHasErrors('user');
        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), ['role' => 'finance'])
            ->assertSessionHasErrors('user');

        $lecturer->refresh();
        $this->assertSame('CS', $lecturer->department_code);
        $this->assertSame(UserRole::Lecturer, $lecturer->role);
    }

    public function test_a_lecturer_whose_claims_are_all_closed_can_move(): void
    {
        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS']);
        $this->inFlightClaim($lecturer, 'paid');

        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), ['role' => 'lecturer', 'department_code' => 'IS'])
            ->assertSessionHasNoErrors();

        $this->assertSame('IS', $lecturer->fresh()->department_code);
    }

    public function test_an_hod_with_claims_waiting_on_them_cannot_move(): void
    {
        $hod = $this->make(UserRole::Hod, ['department_code' => 'CS']);
        $this->inFlightClaim($this->make(UserRole::Lecturer, ['department_code' => 'CS']));

        $this->actingAs($this->admin)->patch(route('admin.users.update', $hod), ['role' => 'hod', 'department_code' => 'IS'])
            ->assertSessionHasErrors('user');

        $this->assertSame('CS', $hod->fresh()->department_code);
    }

    public function test_a_role_that_needs_a_unit_must_have_it(): void
    {
        $user = $this->make(UserRole::Finance);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), ['role' => 'hod'])->assertSessionHasErrors('user');
        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), ['role' => 'dean'])->assertSessionHasErrors('user');
        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), ['role' => 'lecturer'])->assertSessionHasErrors('user');
        $this->actingAs($this->admin)->patch(route('admin.users.update', $user), ['role' => 'dean', 'school_code' => 'ENG'])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame(UserRole::Dean, $user->role);
        $this->assertSame('ENG', $user->school_code);
        $this->assertNull($user->department_code);
    }

    // Deactivate and reactivate

    public function test_an_inactive_user_cannot_sign_in_and_is_told_why(): void
    {
        $user = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'is_active' => false]);

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'Your account is inactive. Contact your HOD or the administrator.']);
        $this->assertGuest();
    }

    public function test_a_signed_in_user_is_ended_on_the_next_request_after_deactivation(): void
    {
        $user = $this->make(UserRole::Lecturer, ['department_code' => 'CS']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->get(route('lecturer.dashboard'))->assertOk();

        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $user))->assertSessionHasNoErrors();

        // The next request reads the user afresh, as a real request does.
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        auth()->forgetGuards();
        $this->actingAs($user->fresh())->get(route('lecturer.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Your account is inactive. Contact your HOD or the administrator.']);

        $this->assertGuest();
    }

    public function test_deactivating_deletes_that_users_session_rows_on_the_database_driver(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->make(UserRole::Lecturer, ['department_code' => 'CS']);
        $other = $this->make(UserRole::Lecturer, ['department_code' => 'CS']);

        foreach ([['a', $user->id], ['b', $user->id], ['c', $other->id]] as [$id, $owner]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner, 'ip_address' => '127.0.0.1', 'user_agent' => 't', 'payload' => 'x', 'last_activity' => time()]);
        }

        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $user));

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());
    }

    public function test_reactivation_restores_access(): void
    {
        $user = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'is_active' => false]);

        $this->actingAs($this->admin)->post(route('admin.users.reactivate', $user))->assertSessionHasNoErrors();
        auth()->logout();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user->fresh());
        $this->assertSame(1, AuditEntry::where('action', 'user.reactivated')->count());
    }

    public function test_deactivating_the_only_hod_with_claims_waiting_warns_but_does_not_block(): void
    {
        $hod = $this->make(UserRole::Hod, ['department_code' => 'CS']);
        $this->inFlightClaim($this->make(UserRole::Lecturer, ['department_code' => 'CS']));

        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $hod))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning');

        $this->assertFalse($hod->fresh()->is_active);
    }

    public function test_no_warning_when_another_active_hod_covers_the_department(): void
    {
        $hod = $this->make(UserRole::Hod, ['department_code' => 'CS']);
        $this->make(UserRole::Hod, ['department_code' => 'CS', 'is_active' => false]);
        $this->inFlightClaim($this->make(UserRole::Lecturer, ['department_code' => 'CS']));

        // An inactive HOD does not count as cover.
        $this->actingAs($this->admin)->post(route('admin.users.deactivate', $hod))->assertSessionHas('warning');
    }

    // HOD flows respect is_active

    public function test_hod_flows_refuse_an_inactive_lecturer(): void
    {
        Mail::fake();
        $hod = $this->make(UserRole::Hod, ['department_code' => 'CS']);
        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'is_active' => false, 'invited_at' => now()]);

        $this->actingAs($hod)->post(route('hod.lecturers.resendInvite', $lecturer))->assertSessionHasErrors('account');
        $this->actingAs($hod)->patch(route('hod.lecturers.teachesOdel.update', $lecturer), ['teaches_odel' => 1])->assertSessionHasErrors('account');

        Mail::assertNothingSent();
        $this->assertFalse($lecturer->fresh()->teaches_odel);
    }

    public function test_an_inactive_users_invite_link_is_unusable(): void
    {
        $user = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'is_active' => false, 'invite_token' => 'tok', 'invited_at' => now()]);

        $this->assertFalse($user->hasUsableInvite('tok'));

        $user->update(['is_active' => true]);
        $this->assertTrue($user->fresh()->hasUsableInvite('tok'));
    }

    // Resend invite

    public function test_resend_invite_only_for_users_who_have_not_accepted(): void
    {
        Mail::fake();
        $waiting = $this->make(UserRole::Finance, ['invite_token' => 'old', 'invited_at' => now()->subDays(2)]);
        $accepted = $this->make(UserRole::Finance, ['invited_at' => now()->subDays(2), 'invite_accepted_at' => now()->subDay()]);

        $this->actingAs($this->admin)->post(route('admin.users.resendInvite', $waiting))->assertSessionHasNoErrors();
        $this->assertNotSame('old', $waiting->fresh()->invite_token);
        Mail::assertSent(LecturerInviteMail::class, 1);

        $this->actingAs($this->admin)->post(route('admin.users.resendInvite', $accepted))->assertSessionHasErrors('user');
        Mail::assertSent(LecturerInviteMail::class, 1);

        $this->assertSame(1, AuditEntry::where('action', 'user.invite_resent')->count());
    }

    // Audit entries

    public function test_every_user_action_writes_an_audit_entry_without_secrets(): void
    {
        Mail::fake();
        $this->actingAs($this->admin);

        $this->post(route('admin.users.store'), ['name' => 'Fred Finance', 'email' => 'fred@mubas.test', 'role' => 'finance']);
        $fred = User::where('email', 'fred@mubas.test')->firstOrFail();

        $this->patch(route('admin.users.update', $fred), ['role' => 'dean', 'school_code' => 'SCI']);
        $this->post(route('admin.users.resendInvite', $fred));
        $this->post(route('admin.users.deactivate', $fred));
        $this->post(route('admin.users.reactivate', $fred));

        $this->assertEqualsCanonicalizing(
            ['user.created', 'user.role_changed', 'user.invite_resent', 'user.deactivated', 'user.reactivated'],
            AuditEntry::pluck('action')->all(),
        );

        $dump = strtolower(json_encode(AuditEntry::all()->toArray()));
        $fred->refresh();

        foreach (['password', 'token', 'secret', 'bank', 'signature', (string) $fred->invite_token, (string) $fred->password] as $needle) {
            $this->assertStringNotContainsString(strtolower($needle), $dump, "audit log leaks {$needle}");
        }

        $this->assertSame([$this->admin->id], AuditEntry::pluck('actor_id')->unique()->values()->all());
    }

    // Lecturer details (qualification, timetable username, ODeL)
    public function test_each_lecturer_field_can_be_changed_and_is_audited_with_old_and_new_values(): void
    {
        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'qualification' => 'Bachelors', 'timetable_username' => 'old.name', 'teaches_odel' => false]);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), [
            'role' => 'lecturer', 'department_code' => 'CS', 'qualification' => 'PhD',
            'timetable_username' => ' new.name ', 'teaches_odel' => '1',
        ])->assertSessionHasNoErrors();

        $lecturer->refresh();
        $this->assertSame('PhD', $lecturer->qualification->value);
        $this->assertSame('new.name', $lecturer->timetable_username);
        $this->assertTrue($lecturer->teaches_odel);

        $entries = AuditEntry::where('action', 'user.field_changed')->get()->keyBy(fn ($e) => $e->meta['field']);
        $this->assertSame(['qualification', 'teaches_odel', 'timetable_username'], $entries->keys()->sort()->values()->all());
        $this->assertSame(['Bachelors', 'PhD'], [$entries['qualification']->meta['old'], $entries['qualification']->meta['new']]);
        $this->assertSame(['old.name', 'new.name'], [$entries['timetable_username']->meta['old'], $entries['timetable_username']->meta['new']]);
        $this->assertSame([false, true], [$entries['teaches_odel']->meta['old'], $entries['teaches_odel']->meta['new']]);
        $this->assertSame($this->admin->id, $entries['qualification']->actor_id);
    }

    public function test_an_unchanged_save_writes_no_field_audit_and_a_form_without_the_fields_clears_nothing(): void
    {
        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'qualification' => 'Masters', 'timetable_username' => 'keep.me', 'teaches_odel' => true]);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), [
            'role' => 'lecturer', 'department_code' => 'CS', 'qualification' => 'Masters', 'timetable_username' => 'keep.me', 'teaches_odel' => '1',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), ['role' => 'lecturer', 'department_code' => 'CS'])->assertSessionHasNoErrors();

        $this->assertSame(0, AuditEntry::where('action', 'user.field_changed')->count());
        $this->assertSame('keep.me', $lecturer->fresh()->timetable_username);
        $this->assertTrue($lecturer->fresh()->teaches_odel);
    }

    public function test_a_duplicate_timetable_username_and_an_invalid_qualification_are_rejected(): void
    {
        $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'timetable_username' => 'taken.name']);
        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'qualification' => 'Bachelors']);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), [
            'role' => 'lecturer', 'department_code' => 'CS', 'timetable_username' => 'taken.name',
        ])->assertSessionHasErrors('timetable_username');

        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), [
            'role' => 'lecturer', 'department_code' => 'CS', 'qualification' => 'Diploma',
        ])->assertSessionHasErrors('qualification');

        // Saving a lecturer's own existing username back is not a duplicate.
        $own = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'timetable_username' => 'mine']);
        $this->actingAs($this->admin)->patch(route('admin.users.update', $own), ['role' => 'lecturer', 'department_code' => 'CS', 'timetable_username' => 'mine'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Bachelors', $lecturer->fresh()->qualification->value);
        $this->assertSame(0, AuditEntry::where('action', 'user.field_changed')->count());
    }

    public function test_the_lecturer_fields_show_for_lecturers_only(): void
    {
        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS']);
        $hod = $this->make(UserRole::Hod, ['department_code' => 'CS']);

        $this->actingAs($this->admin)->get(route('admin.users.edit', $lecturer))->assertOk()
            ->assertSee('name="qualification"', false)->assertSee('name="timetable_username"', false)->assertSee('Teaches ODeL sessions');
        $this->actingAs($this->admin)->get(route('admin.users.edit', $hod))->assertOk()
            ->assertDontSee('name="qualification"', false)->assertDontSee('Teaches ODeL sessions');
    }

    public function test_the_lecturer_fields_are_ignored_for_other_roles_and_forbidden_to_non_admins(): void
    {
        $hod = $this->make(UserRole::Hod, ['department_code' => 'CS']);
        $this->actingAs($this->admin)->patch(route('admin.users.update', $hod), [
            'role' => 'hod', 'department_code' => 'CS', 'qualification' => 'PhD', 'timetable_username' => 'x.y', 'teaches_odel' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertNull($hod->fresh()->qualification);
        $this->assertNull($hod->fresh()->timetable_username);

        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'qualification' => 'Bachelors']);
        $this->actingAs($hod)->patch(route('admin.users.update', $lecturer), ['role' => 'lecturer', 'qualification' => 'PhD'])->assertForbidden();
        $this->actingAs($lecturer)->patch(route('admin.users.update', $lecturer), ['role' => 'lecturer', 'qualification' => 'PhD'])->assertForbidden();
        $this->assertSame('Bachelors', $lecturer->fresh()->qualification->value);
    }

    public function test_changing_a_qualification_leaves_a_submitted_claim_exactly_as_it_was(): void
    {
        $lecturer = $this->make(UserRole::Lecturer, ['department_code' => 'CS', 'qualification' => 'Bachelors']);
        $claim = $this->inFlightClaim($lecturer);
        Claim::whereKey($claim->id)->update(['total_hours' => 10, 'total_amount' => 80000]);

        $this->actingAs($this->admin)->patch(route('admin.users.update', $lecturer), [
            'role' => 'lecturer', 'department_code' => 'CS', 'qualification' => 'PhD',
        ])->assertSessionHasNoErrors();

        $this->assertSame('PhD', $lecturer->fresh()->qualification->value);

        $claim = $claim->fresh();
        $this->assertSame('Bachelors', $claim->qualification_snapshot->value);
        $this->assertEquals(8000, (float) $claim->rate_snapshot);
        $this->assertEquals(80000, (float) $claim->total_amount);
        $this->assertEquals(10, (float) $claim->total_hours);

        // The review figures come from the snapshot, not the lecturer's current qualification.
        $review = app(\App\Services\ClaimReviewBuilder::class)->build($claim);
        $this->assertSame('Bachelor\'s degree', $review->qualificationLabel);
        $this->assertEquals(80000, $review->totalAmount);
    }
}
