<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Mail\LecturerInviteMail;
use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Search and listing for HOD onboarding of part-time lecturers. The
 * timetable API's part_timer flag is unreliable — verified part-timers
 * have shown up as false — so search never filters on it. Only the HOD
 * actually knows who they contracted; this just helps them find the
 * record and see who already has access.
 */
class LecturerOnboardingService
{
    /**
     * Every timetable_lecturers row in the HOD's own department, optionally
     * narrowed by name or username, each paired with the system account
     * already linked to it (if any).
     *
     * @return Collection<int, array{record: TimetableLecturer, account: ?User}>
     */
    public function search(User $hod, ?string $query): Collection
    {
        $records = TimetableLecturer::query()
            ->where('department_code', $hod->department_code)
            ->when(filled($query), fn ($builder) => $builder->where(
                fn ($inner) => $inner
                    ->where('teacher_name', 'like', '%'.$query.'%')
                    ->orWhere('username', 'like', '%'.$query.'%')
            ))
            ->orderBy('teacher_name')
            ->get();

        $accounts = User::query()
            ->whereIn('timetable_username', $records->pluck('username'))
            ->get()
            ->keyBy('timetable_username');

        return $records->map(fn (TimetableLecturer $record) => [
            'record' => $record,
            'account' => $accounts->get($record->username),
        ]);
    }

    /**
     * The part-time lecturers this HOD has personally onboarded — their
     * record of who they've given system access to.
     */
    public function onboardedList(User $hod): Collection
    {
        return $hod->onboardedLecturers()
            ->withCount('claims')
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Creates the account and immediately sends the invite — a HOD never
     * ends up with an onboarded lecturer who wasn't told about it. No real
     * password is set: a random hash nobody knows stands in until the
     * lecturer accepts their invite and chooses their own.
     */
    public function onboard(User $hod, ?TimetableLecturer $timetableRecord, array $data): User
    {
        $name = $timetableRecord
            ? ($timetableRecord->teacher_name ?: $timetableRecord->username)
            : $data['name'];

        $lecturer = User::create([
            'name' => $name,
            'email' => $data['email'],
            'password' => Hash::make(Str::random(60)),
            'role' => UserRole::Lecturer,
            'department_code' => $hod->department_code,
            'timetable_username' => $timetableRecord?->username,
            'qualification' => $data['qualification'],
            'teaches_odel' => (bool) ($data['teaches_odel'] ?? false),
            'onboarded_by_id' => $hod->id,
        ]);

        $this->sendInvite($lecturer);

        return $lecturer;
    }

    /**
     * The only lecturer attribute the HOD can change after onboarding —
     * whether a lecturer teaches ODeL is often only discovered once they're
     * already contracted, so this can't be a create-time-only decision.
     */
    public function setTeachesOdel(User $lecturer, bool $value): void
    {
        $this->ensureActive($lecturer);

        $lecturer->update(['teaches_odel' => $value]);
    }

    /**
     * Regenerates the invite token, which is what actually invalidates the
     * previous link — its own signature can still be cryptographically
     * valid for up to 7 days, but the accept route also checks the token
     * in the URL against this fresh one.
     */
    public function resendInvite(User $lecturer): void
    {
        $this->ensureActive($lecturer);

        $this->sendInvite($lecturer);
    }

    /** A deactivated account is left alone by the HOD flows until an admin reactivates it. */
    protected function ensureActive(User $user): void
    {
        if (! $user->isActive()) {
            throw ValidationException::withMessages(['account' => 'This account is inactive. Ask the administrator to reactivate it first.']);
        }
    }

    protected function sendInvite(User $lecturer): void
    {
        $lecturer->forceFill([
            'invite_token' => Str::random(40),
            'invited_at' => now(),
        ])->save();

        $acceptUrl = URL::temporarySignedRoute(
            'invite.accept',
            now()->addDays(User::INVITE_EXPIRY_DAYS),
            ['lecturer' => $lecturer->id, 'token' => $lecturer->invite_token],
        );

        $this->send($lecturer->email, new LecturerInviteMail($lecturer, $acceptUrl), 'lecturer invite email');
    }

    protected function send(string $email, Mailable $mailable, string $description): void
    {
        try {
            Mail::to($email)->send($mailable);
        } catch (Throwable $e) {
            Log::error("Failed to send {$description}.", [
                'email' => $email,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
