<?php

namespace App\Enums;

enum SessionSource: string
{
    case Timetable = 'timetable';
    case Manual = 'manual';
}
