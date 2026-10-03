<?php

namespace Tests\Feature\Hod;

use App\Enums\UserRole;
use App\Mail\LecturerInviteMail;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LecturerOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function makeHod(string $departmentCode = 'CS'): User
    {
        return User::factory()->create(['role' => UserRole::Hod, 'department_code' => $departmentCode]);
    }

    protected function makeTimetableLecturer(string $username, string $departmentCode, ?string $name = null): TimetableLecturer
    {
        return TimetableLecturer::create([
            'username' => $username,
            'teacher_name' => $name,
            'department_code' => $departmentCode,
            'modules' => [],
        ]);
    }

    public function test_the_onboard_form_shows_the_timetable_record_read_only_when_linked(): void
    {
        $hod = $this->makeHod('CS');
        $this->makeTimetableLecturer('gphiri', 'CS', 'Grace Phiri');

        $response = $this->actingAs($hod)->get(route('hod.lecturers.onboard.create', 'gphiri'));

        $response->assertOk();
        $response->assertSee('Grace Phiri');
        $response->assertSee('value="gphiri"', false);
        // Read-only — no editable name field for a linked record.
        $response->assertDontSee('name="name"', false);
    }

    public function test_the_onboard_form_shows_a_name_input_when_not_linked_to_a_timetable_record(): void
    {
        $hod = $this->makeHod('CS');

        $response = $this->actingAs($hod)->get(route('hod.lecturers.onboard.create'));

        $response->assertOk();
        $response->assertSee('name="name"', false);
        $response->assertDontSee('name="timetable_username"', false);
    }

    public function test_onboarding_from_a_timetable_record_creates_a_linked_user_and_sends_an_invite(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $record = $this->makeTimetableLecturer('gphiri', 'CS', 'Grace Phiri');

        $response = $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'timetable_username' => 'gphiri',
            'email' => 'grace.phiri@example.com',
            'qualification' => 'Masters',
        ]);

        $lecturer = User::where('email', 'grace.phiri@example.com')->first();
        $this->assertNotNull($lecturer);
        $response->assertRedirect(route('hod.lecturers.show', $lecturer));

        $this->assertSame('Grace Phiri', $lecturer->name);
        $this->assertSame('gphiri', $lecturer->timetable_username);
        $this->assertSame('CS', $lecturer->department_code);
        $this->assertTrue($lecturer->isLecturer());
        $this->assertSame('Masters', $lecturer->qualification->value);
        $this->assertSame($hod->id, $lecturer->onboarded_by_id);
        $this->assertNotNull($lecturer->invited_at);
        $this->assertNull($lecturer->invite_accepted_at);
        $this->assertFalse(Hash::check('password', $lecturer->password));

        Mail::assertSent(LecturerInviteMail::class, fn (LecturerInviteMail $mail) => $mail->hasTo('grace.phiri@example.com'));
    }

    public function test_onboarding_someone_who_already_has_an_account_does_not_duplicate_it(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $record = $this->makeTimetableLecturer('twyson', 'CS', 'Thoko Wyson');

        $existing = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
            'timetable_username' => 'twyson',
        ]);

        $response = $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'timetable_username' => 'twyson',
            'email' => 'someone.else@example.com',
            'qualification' => 'Bachelors',
        ]);

        $response->assertRedirect(route('hod.lecturers.show', $existing));
        $this->assertSame(1, User::where('timetable_username', 'twyson')->count());
        Mail::assertNotSent(LecturerInviteMail::class);
    }

    public function test_visiting_the_onboard_form_for_an_already_linked_record_redirects_to_its_account(): void
    {
        $hod = $this->makeHod('CS');
        $this->makeTimetableLecturer('kmwale', 'CS', 'Kondwani Mwale');

        $existing = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
            'timetable_username' => 'kmwale',
        ]);

        $response = $this->actingAs($hod)->get(route('hod.lecturers.onboard.create', 'kmwale'));

        $response->assertRedirect(route('hod.lecturers.show', $existing));
    }

    public function test_a_lecturer_can_be_onboarded_without_a_timetable_record(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');

        $response = $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'name' => 'Chisomo Banda',
            'email' => 'chisomo.banda@example.com',
            'qualification' => 'PhD',
        ]);

        $lecturer = User::where('email', 'chisomo.banda@example.com')->first();
        $this->assertNotNull($lecturer);
        $response->assertRedirect(route('hod.lecturers.show', $lecturer));

        $this->assertSame('Chisomo Banda', $lecturer->name);
        $this->assertNull($lecturer->timetable_username);
        $this->assertSame('CS', $lecturer->department_code);

        Mail::assertSent(LecturerInviteMail::class);
    }

    public function test_checking_teaches_odel_on_the_onboarding_form_sets_the_flag(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');

        $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'name' => 'Odel Banda',
            'email' => 'odel.banda@example.com',
            'qualification' => 'PhD',
            'teaches_odel' => '1',
        ]);

        $lecturer = User::where('email', 'odel.banda@example.com')->first();
        $this->assertTrue($lecturer->teaches_odel);
    }

    /**
     * An unchecked checkbox is simply absent from the submitted form —
     * this is the normal case (most lecturers never teach ODeL), so it
     * must default to false without the HOD having to do anything.
     */
    public function test_leaving_teaches_odel_unchecked_defaults_to_false(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');

        $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'name' => 'Plain Banda',
            'email' => 'plain.banda@example.com',
            'qualification' => 'PhD',
        ]);

        $lecturer = User::where('email', 'plain.banda@example.com')->first();
        $this->assertFalse($lecturer->teaches_odel);
    }

    public function test_a_hod_cannot_onboard_into_another_department(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');
        $this->makeTimetableLecturer('foutsider', 'IS', 'Faith Outsider');

        $response = $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'timetable_username' => 'foutsider',
            'email' => 'faith@example.com',
            'qualification' => 'Bachelors',
        ]);

        $response->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'faith@example.com']);
        Mail::assertNotSent(LecturerInviteMail::class);
    }

    public function test_the_onboarding_form_requires_an_email_and_qualification(): void
    {
        $hod = $this->makeHod('CS');

        $response = $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'name' => 'No Details Yet',
        ]);

        $response->assertSessionHasErrors(['email', 'qualification']);
    }

    public function test_the_email_must_be_unique(): void
    {
        $hod = $this->makeHod('CS');
        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'name' => 'Someone New',
            'email' => 'taken@example.com',
            'qualification' => 'Bachelors',
        ]);

        $response->assertSessionHasErrors(['email']);
    }

    public function test_resending_the_invite_regenerates_the_token_and_sends_a_new_link(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');

        $lecturer = User::factory()->create([
            'role' => UserRole::Lecturer,
            'department_code' => 'CS',
            'onboarded_by_id' => $hod->id,
            'invite_token' => 'original-token',
            'invited_at' => now()->subDays(2),
        ]);

        $response = $this->actingAs($hod)->post(route('hod.lecturers.resendInvite', $lecturer));

        $response->assertRedirect(route('hod.lecturers.show', $lecturer));

        $lecturer->refresh();
        $this->assertNotSame('original-token', $lecturer->invite_token);
        $this->assertTrue($lecturer->invited_at->greaterThan(now()->subMinute()));

        Mail::assertSent(LecturerInviteMail::class, fn (LecturerInviteMail $mail) => str_contains($mail->acceptUrl, 'token='.$lecturer->invite_token)
        );
    }

    public function test_a_hod_cannot_resend_an_invite_for_a_lecturer_in_another_department(): void
    {
        $hod = $this->makeHod('CS');
        $lecturer = User::factory()->create(['role' => UserRole::Lecturer, 'department_code' => 'IS']);

        $response = $this->actingAs($hod)->post(route('hod.lecturers.resendInvite', $lecturer));

        $response->assertForbidden();
    }

    public function test_the_invite_link_is_signed_and_can_be_visited(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');

        $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'name' => 'Link Tester',
            'email' => 'link.tester@example.com',
            'qualification' => 'Bachelors',
        ]);

        $capturedUrl = null;
        Mail::assertSent(LecturerInviteMail::class, function (LecturerInviteMail $mail) use (&$capturedUrl) {
            $capturedUrl = $mail->acceptUrl;

            return true;
        });

        $this->assertNotNull($capturedUrl);
        $this->assertStringContainsString('signature=', $capturedUrl);
        $this->assertStringContainsString('expires=', $capturedUrl);

        $this->get($capturedUrl)->assertOk();
    }

    public function test_a_tampered_invite_link_is_rejected(): void
    {
        Mail::fake();
        $hod = $this->makeHod('CS');

        $this->actingAs($hod)->post(route('hod.lecturers.onboard.store'), [
            'name' => 'Tamper Tester',
            'email' => 'tamper.tester@example.com',
            'qualification' => 'Bachelors',
        ]);

        $capturedUrl = null;
        Mail::assertSent(LecturerInviteMail::class, function (LecturerInviteMail $mail) use (&$capturedUrl) {
            $capturedUrl = $mail->acceptUrl;

            return true;
        });

        // Any change to a signed URL's query string invalidates its signature.
        $tamperedUrl = $capturedUrl.'&tampered=1';

        $this->get($tamperedUrl)->assertForbidden();
    }
}
