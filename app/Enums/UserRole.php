<?php

namespace App\Enums;

enum UserRole: string
{
    case Lecturer = 'lecturer';
    case Hod = 'hod';
    case Dean = 'dean';
    case Finance = 'finance';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Lecturer => 'Lecturer',
            self::Hod => 'Head of Department',
            self::Dean => 'Dean',
            self::Finance => 'Finance',
            self::Admin => 'Administrator',
        };
    }

    public function dashboardRoute(): string
    {
        return match ($this) {
            self::Lecturer => route('lecturer.dashboard', absolute: false),
            self::Hod => route('hod.approvals', absolute: false),
            self::Dean => route('dean.approvals', absolute: false),
            self::Finance => route('finance.approvals', absolute: false),
            self::Admin => route('admin.dashboard', absolute: false),
        };
    }
}
