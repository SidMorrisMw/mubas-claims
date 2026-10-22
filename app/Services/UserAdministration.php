<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Enums\Qualification;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\Department;
use App\Models\School;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The admin's user management: the list, inviting staff, changing role or
 * unit, and deactivating. Every refusal is a ValidationException keyed
 * "user" so the page shows it as a plain message, and every change writes
 * an audit entry.
 */
class UserAdministration
{
    public const STATUSES = ['all' => 'All', 'active' => 'Active', 'invited' => 'Invited', 'inactive' => 'Inactive'];

    /** Roles an admin can invite as staff. Lecturers come through their HOD. */
    public const STAFF_ROLES = [UserRole::Hod, UserRole::Dean, UserRole::Finance, UserRole::Admin];

    public function __construct(
        protected AuditLog $audit,
        protected LecturerOnboardingService $onboarding,
    ) {}

    /**
     * @param  array{q?: ?string, role?: ?string, status?: ?string}  $filters
     */
    public function page(array $filters): LengthAwarePaginator
    {
        $term = Claim::searchTerm($filters['q'] ?? null);
        $like = $term === '' ? null : Claim::likePattern($term);
        $role = UserRole::tryFrom((string) ($filters['role'] ?? ''));
        $status = $filters['status'] ?? 'all';
        $waiting = fn ($q) => $q->whereNotNull('invited_at')->whereNull('invite_accepted_at');

        return User::query()
            ->when($like, fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw("LOWER(users.name) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(users.email) LIKE ? ESCAPE '!'", [$like])))
            ->when($role, fn ($q) => $q->where('role', $role->value))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($status === 'invited', fn ($q) => $q->where('is_active', true)->where($waiting))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true)->whereNot($waiting))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();
    }

    /** Names for the department or school column: two queries however many users. */
    public function unitNames(): array
    {
        return [
            'departments' => Department::pluck('name', 'code')->all(),
            'schools' => School::pluck('name', 'code')->all(),
        ];
    }

    public function statusLabel(User $user): string
    {
        if (! $user->isActive()) {
            return 'Inactive';
        }

        return $this->isWaitingToAccept($user) ? 'Invited' : 'Active';
    }

    public function isWaitingToAccept(User $user): bool
    {
        return $user->invited_at !== null && $user->invite_accepted_at === null;
    }

    public function invite(User $admin, array $data): User
    {
        $role = UserRole::from($data['role']);
        [$department, $school] = $this->unitFor($role, $data['department_code'] ?? null, $data['school_code'] ?? null);

        $this->ensureSingleHod(null, $role, $department);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make(Str::random(60)),
            'role' => $role,
            'department_code' => $department,
            'school_code' => $school,
            'onboarded_by_id' => $admin->id,
        ]);

        // The same signed invite and password setup the HOD flow uses.
        $this->onboarding->resendInvite($user);

        $this->audit->record('user.created', "Invited {$user->name} as {$role->label()}", $user, [
            'role' => $role->value, 'department_code' => $department, 'school_code' => $school,
        ]);

        return $user;
    }

    public function changeRoleAndUnit(User $actor, User $user, UserRole $role, ?string $department, ?string $school): User
    {
        $this->ensureNotSelf($actor, $user);
        [$department, $school] = $this->unitFor($role, $department, $school);

        if ($user->role === $role && $user->department_code === $department && $user->school_code === $school) {
            return $user;
        }

        $this->ensureNoClaimsInFlight($user);

        if ($user->isAdmin() && $role !== UserRole::Admin) {
            $this->ensureAnotherAdminRemains($user);
        }

        if ($user->isActive()) {
            $this->ensureSingleHod($user, $role, $department);
        }

        $old = ['role' => $user->role->value, 'department_code' => $user->department_code, 'school_code' => $user->school_code];

        $user->update(['role' => $role, 'department_code' => $department, 'school_code' => $school]);

        $this->audit->record('user.role_changed', "Changed {$user->name} to {$role->label()}", $user, [
            'old' => $old,
            'new' => ['role' => $role->value, 'department_code' => $department, 'school_code' => $school],
        ]);

        return $user;
    }

    /**
     * A lecturer's qualification, timetable username and ODeL flag, each
     * audited with its old and new value. A blank qualification leaves the
     * current one alone. A submitted claim is never touched: its rate and
     * qualification were frozen when it was submitted.
     */
    public function changeLecturerDetails(User $actor, User $user, ?Qualification $qualification, ?string $timetableUsername, bool $teachesOdel): User
    {
        $this->ensureNotSelf($actor, $user);

        if (! $user->isLecturer()) {
            return $user;
        }

        $new = [
            'qualification' => ($qualification ?? $user->qualification)?->value,
            'timetable_username' => $timetableUsername,
            'teaches_odel' => $teachesOdel,
        ];
        $old = [
            'qualification' => $user->qualification?->value,
            'timetable_username' => $user->timetable_username,
            'teaches_odel' => (bool) $user->teaches_odel,
        ];

        $changed = array_keys(array_filter($new, fn ($value, $field) => $value !== $old[$field], ARRAY_FILTER_USE_BOTH));

        if ($changed === []) {
            return $user;
        }

        $user->update(array_intersect_key($new, array_flip($changed)));

        foreach ($changed as $field) {
            $this->audit->record('user.field_changed', 'Changed '.str_replace('_', ' ', $field)." for {$user->name}", $user, [
                'field' => $field,
                'old' => $old[$field],
                'new' => $new[$field],
            ]);
        }

        return $user;
    }

    /**
     * @return array{warning: ?string}
     */
    public function deactivate(User $actor, User $user): array
    {
        $this->ensureNotSelf($actor, $user);

        if ($user->isAdmin()) {
            $this->ensureAnotherAdminRemains($user);
        }

        $warning = $this->onlyHodWithClaimsWaiting($user);

        $user->update(['is_active' => false]);

        // Only the database session driver can be searched by user.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        $this->audit->record('user.deactivated', "Deactivated {$user->name}", $user, ['role' => $user->role->value]);

        return ['warning' => $warning];
    }

    public function reactivate(User $actor, User $user): void
    {
        $this->ensureNotSelf($actor, $user);
        $this->ensureSingleHod($user, $user->role, $user->department_code);

        $user->update(['is_active' => true]);

        $this->audit->record('user.reactivated', "Reactivated {$user->name}", $user, ['role' => $user->role->value]);
    }

    public function resendInvite(User $user): void
    {
        if (! $this->isWaitingToAccept($user)) {
            throw $this->refuse('This user has already accepted their invite.');
        }

        $this->onboarding->resendInvite($user);

        $this->audit->record('user.invite_resent', "Resent the invite to {$user->name}", $user);
    }

    /** The department or school a role needs, validated, with anything else cleared. */
    protected function unitFor(UserRole $role, ?string $department, ?string $school): array
    {
        $needsDepartment = in_array($role, [UserRole::Hod, UserRole::Lecturer], true);
        $needsSchool = $role === UserRole::Dean;

        if ($needsDepartment && ! filled($department)) {
            throw $this->refuse("{$role->label()} needs a department.");
        }

        if ($needsSchool && ! filled($school)) {
            throw $this->refuse('Dean needs a school.');
        }

        if ($needsDepartment && ! Department::where('code', $department)->exists()) {
            throw $this->refuse('Choose a department from the list.');
        }

        if ($needsSchool && ! School::where('code', $school)->exists()) {
            throw $this->refuse('Choose a school from the list.');
        }

        return [$needsDepartment ? $department : null, $needsSchool ? $school : null];
    }

    protected function ensureNotSelf(User $actor, User $user): void
    {
        if ($actor->is($user)) {
            throw $this->refuse('You cannot change or deactivate your own account.');
        }
    }

    protected function ensureAnotherAdminRemains(User $user): void
    {
        $others = User::where('role', UserRole::Admin->value)->where('is_active', true)->whereKeyNot($user->id)->exists();

        if (! $others) {
            throw $this->refuse('At least one active administrator must remain.');
        }
    }

    protected function ensureSingleHod(?User $user, UserRole $role, ?string $department): void
    {
        if ($role !== UserRole::Hod || ! filled($department)) {
            return;
        }

        $existing = User::where('role', UserRole::Hod->value)
            ->where('department_code', $department)
            ->where('is_active', true)
            ->when($user, fn ($q) => $q->whereKeyNot($user->id))
            ->first();

        if ($existing) {
            throw $this->refuse("{$existing->name} is already the active HOD of this department. Deactivate them first.");
        }
    }

    /**
     * A lecturer with a claim in the approval chain, or a reviewer with
     * claims waiting on them, keeps their role and unit until it clears.
     */
    protected function ensureNoClaimsInFlight(User $user): void
    {
        $inFlight = match ($user->role) {
            UserRole::Lecturer => Claim::where('lecturer_id', $user->id)
                ->whereIn('status', [ClaimStatus::Submitted, ClaimStatus::HodApproved, ClaimStatus::DeanApproved])->exists(),
            UserRole::Hod => Claim::awaitingHodDecision($user)->exists(),
            UserRole::Dean => Claim::awaitingDeanDecision($user)->exists(),
            default => false,
        };

        if ($inFlight) {
            throw $this->refuse("{$user->name} has claims in progress. Their role and department or school cannot change until those are decided.");
        }
    }

    /** Only a warning: the claims would wait with nobody to decide them. */
    protected function onlyHodWithClaimsWaiting(User $user): ?string
    {
        if (! $user->isHod() || ! $user->isActive() || ! filled($user->department_code)) {
            return null;
        }

        $another = User::where('role', UserRole::Hod->value)
            ->where('department_code', $user->department_code)
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->exists();

        if ($another) {
            return null;
        }

        $waiting = Claim::awaitingHodDecision($user)->count();

        return $waiting > 0
            ? "{$user->name} was the only active HOD of this department and {$waiting} ".Str::plural('claim', $waiting).' now wait with nobody to approve. Assign another HOD.'
            : null;
    }

    protected function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['user' => $message]);
    }
}
