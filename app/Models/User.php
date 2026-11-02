<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Casts\EncryptedBankField;
use App\Enums\InviteStatus;
use App\Enums\Qualification;
use App\Enums\UserRole;
use App\Mail\BankDetailsChangedMail;
use App\Services\AuditLog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'is_active',
    'timetable_username',
    'department_code',
    'school_code',
    'qualification',
    'teaches_odel',
    'bank_name',
    'bank_branch',
    'account_number',
    'account_holder_name',
    'signature_path',
    'synced_at',
    'invite_token',
    'invited_at',
    'invite_accepted_at',
    'onboarded_by_id',
])]
#[Hidden(['password', 'remember_token', 'invite_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * How long an onboarding invite link stays valid — shared by the
     * signed URL's own expiry and the pending/expired split shown in the
     * HOD's lecturer list, so the two never disagree.
     */
    public const INVITE_EXPIRY_DAYS = 7;

    /** The four bank fields whose change is reported to the user. */
    public const BANK_FIELDS = ['bank_name', 'bank_branch', 'account_number', 'account_holder_name'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'synced_at' => 'datetime',
            'qualification' => Qualification::class,
            'teaches_odel' => 'boolean',
            'is_active' => 'boolean',
            'account_number' => EncryptedBankField::class,
            'account_holder_name' => EncryptedBankField::class,
            'invited_at' => 'datetime',
            'invite_accepted_at' => 'datetime',
        ];
    }

    /**
     * Whenever a bank field changes, by any path that saves the model, the
     * user is emailed and an audit entry written. Field names only, never
     * values, in both.
     */
    protected static function booted(): void
    {
        static::updated(function (self $user) {
            $changed = array_values(array_filter(
                self::BANK_FIELDS,
                fn (string $field) => $user->wasChanged($field),
            ));

            if ($changed === []) {
                return;
            }

            // First-time entry (every changed field was empty before) is not a change worth reporting.
            $hadValue = array_filter($changed, fn (string $field) => filled($user->getOriginal($field)));

            if ($hadValue === []) {
                return;
            }

            app(AuditLog::class)->record('user.bank_changed', "Bank details changed for {$user->name}", $user, [
                'user_id' => $user->id,
                'fields' => $changed,
            ]);

            try {
                Mail::to($user->email)->send(new BankDetailsChangedMail($user));
            } catch (Throwable $e) {
                Log::error('Failed to send bank details changed email.', ['user_id' => $user->id, 'message' => $e->getMessage()]);
            }
        });
    }

    public function maskedAccountNumber(): ?string
    {
        return EncryptedBankField::mask($this->account_number);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class, 'lecturer_id');
    }

    public function onboardedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'onboarded_by_id');
    }

    /**
     * The part-time lecturers this HOD has personally onboarded — their
     * record of who they've given system access to.
     */
    public function onboardedLecturers(): HasMany
    {
        return $this->hasMany(self::class, 'onboarded_by_id');
    }

    /**
     * Null for an account never onboarded through an invite (e.g. an
     * HOD/Dean/Finance/admin account, or a lecturer created before this
     * flow existed) — there's nothing to report a status for.
     */
    public function inviteStatus(): ?InviteStatus
    {
        if (! $this->invited_at) {
            return null;
        }

        if ($this->invite_accepted_at) {
            return InviteStatus::Accepted;
        }

        return $this->invited_at->addDays(self::INVITE_EXPIRY_DAYS)->isPast()
            ? InviteStatus::Expired
            : InviteStatus::Pending;
    }

    /**
     * Whether $token is the one currently outstanding for this invite —
     * the single check that has to agree everywhere a link might be used:
     * wrong or stale token (a resend moved on without this one), already
     * accepted, or past its 7 days all make a link unusable, and this is
     * the one place that rule lives.
     */
    public function hasUsableInvite(?string $token): bool
    {
        return $token !== null
            && $this->invite_token !== null
            && $this->isActive()
            && hash_equals($this->invite_token, $token)
            && $this->inviteStatus() === InviteStatus::Pending;
    }

    /**
     * All four bank fields are required together — either fully set or
     * fully absent (enforced at the request layer), so checking one is
     * normally enough, but every field is checked here to stay correct
     * even if that invariant is ever violated directly in the database.
     */
    public function hasBankDetails(): bool
    {
        return filled($this->bank_name)
            && filled($this->bank_branch)
            && filled($this->account_number)
            && filled($this->account_holder_name);
    }

    /**
     * A native enum cast returns null for a null column and throws for an
     * unrecognized value. Neither is acceptable here — every user must have
     * a role the app can route on — so this accessor guarantees a valid
     * UserRole no matter what's actually in the database.
     */
    protected function role(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => UserRole::tryFrom((string) $value) ?? UserRole::Lecturer,
            set: fn (UserRole|string $value) => $value instanceof UserRole ? $value->value : $value,
        );
    }

    /**
     * Only lecturers own claims (every claim route sits behind the
     * lecturer role), so only they have bank details to keep.
     */
    public function canOwnClaims(): bool
    {
        return $this->isLecturer();
    }

    /**
     * A deactivated account cannot sign in or keep a session. A user object
     * built without the column (null) counts as active, like the database default.
     */
    public function isActive(): bool
    {
        return $this->is_active !== false;
    }

    /** Leading words that are a title, not a name (matched without the trailing dot, any case). */
    protected const NAME_TITLES = ['mr', 'mrs', 'ms', 'miss', 'dr', 'prof', 'professor', 'eng', 'rev', 'hon', 'sir'];

    /**
     * The name to greet the user by: the first word that is not a title. A
     * name made only of titles (or empty) falls back to the full name.
     */
    public function firstName(): string
    {
        return $this->nameWords()[0] ?? trim((string) $this->name);
    }

    /**
     * Up to two capital letters for the avatar: the first letters of the
     * first two words that are not titles. A name made only of titles falls
     * back to the first two letters of the full name.
     */
    public function initials(): string
    {
        $words = array_slice($this->nameWords(), 0, 2);

        if ($words === []) {
            return mb_strtoupper(mb_substr(trim((string) $this->name), 0, 2));
        }

        return mb_strtoupper(implode('', array_map(fn (string $word) => mb_substr($word, 0, 1), $words)));
    }

    /**
     * The words of the name once leading titles are dropped.
     *
     * @return list<string>
     */
    protected function nameWords(): array
    {
        $words = preg_split('/\s+/', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY);

        while ($words !== [] && in_array(strtolower(rtrim($words[0], '.')), self::NAME_TITLES, true)) {
            array_shift($words);
        }

        return $words;
    }

    public function isLecturer(): bool
    {
        return $this->role === UserRole::Lecturer;
    }

    public function isHod(): bool
    {
        return $this->role === UserRole::Hod;
    }

    public function isDean(): bool
    {
        return $this->role === UserRole::Dean;
    }

    public function isFinance(): bool
    {
        return $this->role === UserRole::Finance;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }
}
