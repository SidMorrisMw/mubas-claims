<?php

namespace App\Http\Controllers\Hod;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class ApprovalsController extends Controller
{
    public function index(): View
    {
        $pending = [
            [
                'key' => 'morrice',
                'id' => 'CLM-2025-09',
                'lecturer' => 'Morrice Nkhoma',
                'dept' => 'Computer Science',
                'tier' => "Master's tier",
                'hours' => '5 hours',
                'extras' => '65 scripts, 3 hrs invigilation',
                'total' => 'MWK 385,000',
            ],
            [
                'key' => 'phiri',
                'id' => 'CLM-2025-12',
                'lecturer' => 'Dr. E. Phiri',
                'dept' => 'Information Systems',
                'tier' => 'PhD tier',
                'hours' => '12 hours',
                'extras' => 'None',
                'total' => 'MWK 420,000',
            ],
            [
                'key' => 'banda',
                'id' => 'CLM-2025-14',
                'lecturer' => 'Mrs. C. Banda',
                'dept' => 'Computing Infrastructure',
                'tier' => "Bachelor's tier",
                'hours' => '8 hours',
                'extras' => '20 scripts marked',
                'total' => 'MWK 160,000',
            ],
        ];

        $ownClaims = [
            ['id' => 'CLM-HOD-012', 'period' => 'August 2025', 'module' => 'Advanced Cyber Security (MSc-CS-511)', 'hours' => 6, 'amount' => 'MWK 210,000', 'status' => 'Paid'],
            ['id' => 'CLM-HOD-009', 'period' => 'July 2025', 'module' => 'Advanced Cyber Security (MSc-CS-511)', 'hours' => 8, 'amount' => 'MWK 280,000', 'status' => 'Paid'],
            ['id' => 'CLM-HOD-004', 'period' => 'June 2025', 'module' => 'MSc research supervision', 'hours' => 4, 'amount' => 'MWK 140,000', 'status' => 'With Dean'],
        ];

        return view('hod.approvals', compact('pending', 'ownClaims'));
    }
}
