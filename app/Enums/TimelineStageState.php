<?php

namespace App\Enums;

enum TimelineStageState: string
{
    case Completed = 'completed';
    case Current = 'current';
    case Upcoming = 'upcoming';
    case Rejected = 'rejected';
}
