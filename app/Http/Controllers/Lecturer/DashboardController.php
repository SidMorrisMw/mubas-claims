<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'hours_this_cycle' => 8,
            'hours_breakdown' => '5 lecturing · 3 invigilation',
            'pending_value' => 'MWK 385,000',
            'paid_this_year' => 'MWK 1,120,000',
            'paid_claims_count' => 4,
        ];

        $claims = [
            ['id' => 'CLM-2025-09', 'period' => 'September 2025', 'amount' => 'MWK 385,000', 'status' => 'With HOD'],
            ['id' => 'CLM-2025-08', 'period' => 'August 2025', 'amount' => 'MWK 310,000', 'status' => 'Paid'],
            ['id' => 'CLM-2025-07', 'period' => 'July 2025', 'amount' => 'MWK 425,000', 'status' => 'Paid'],
        ];

        $modules = [
            ['code' => 'CIT-PRJ-411', 'name' => 'Project I', 'group' => 'Class group BIS4'],
            ['code' => 'CS-OS-211', 'name' => 'Operating Systems', 'group' => 'Class group BCS2'],
        ];

        return view('lecturer.dashboard', compact('stats', 'claims', 'modules'));
    }
}
