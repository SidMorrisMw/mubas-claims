<?php

namespace App\Enums;

enum InvigilationType: string
{
    case Exam = 'exam';
    case Deferred = 'deferred';
    case Supplementary = 'supplementary';

    public function label(): string
    {
        return match ($this) {
            self::Exam => 'Exam',
            self::Deferred => 'Deferred',
            self::Supplementary => 'Supplementary',
        };
    }

    /**
     * The explicit duty label shown on forms and review pages, so
     * invigilation is never a bare "Deferred".
     */
    public function dutyLabel(): string
    {
        return match ($this) {
            self::Exam => 'Invigilation (Exam)',
            self::Deferred => 'Invigilation (Deferred exam)',
            self::Supplementary => 'Invigilation (Supplementary exam)',
        };
    }
}
