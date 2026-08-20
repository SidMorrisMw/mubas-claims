<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Qualification;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'timetable_username',
    'department_code',
    'school_code',
    'qualification',
    'bank_name',
    'bank_branch',
    'account_number',
    'account_holder_name',
    'signature_path',
    'synced_at',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
        ];
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class, 'lecturer_id');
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
