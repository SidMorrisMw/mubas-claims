<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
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
    'account_number',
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
            'role' => UserRole::class,
            'synced_at' => 'datetime',
        ];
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
