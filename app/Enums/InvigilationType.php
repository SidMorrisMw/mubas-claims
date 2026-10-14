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
}
