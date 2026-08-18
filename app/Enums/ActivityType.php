<?php

namespace App\Enums;

enum ActivityType: string
{
    case Teaching = 'teaching';
    case Marking = 'marking';
    case Invigilation = 'invigilation';
    case Consultation = 'consultation';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Teaching => 'Teaching',
            self::Marking => 'Marking',
            self::Invigilation => 'Invigilation',
            self::Consultation => 'Consultation',
            self::Other => 'Other',
        };
    }
}
