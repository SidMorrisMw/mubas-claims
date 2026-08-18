<?php

namespace App\Enums;

enum Qualification: string
{
    case PhD = 'PhD';
    case Masters = 'Masters';
    case Bachelors = 'Bachelors';

    public function label(): string
    {
        return match ($this) {
            self::PhD => 'PhD',
            self::Masters => "Master's degree",
            self::Bachelors => "Bachelor's degree",
        };
    }
}
