<?php

namespace App\Enums;

enum ApprovalStage: string
{
    case Hod = 'hod';
    case Dean = 'dean';
    case Finance = 'finance';
}
