<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Services\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request, AuditLog $log): View
    {
        $filters = $request->only(['group', 'from', 'to', 'q']);

        return view('admin.audit.index', [
            'entries' => $log->page($filters),
            'q' => Claim::searchTerm($filters['q'] ?? null),
            'group' => array_key_exists($filters['group'] ?? '', AuditLog::GROUPS) ? $filters['group'] : 'all',
            'from' => $filters['from'] ?? '',
            'to' => $filters['to'] ?? '',
        ]);
    }
}
