<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSemesterNumberRequest;
use App\Models\Semester;
use App\Services\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SemestersController extends Controller
{
    public function __construct(protected AuditLog $audit) {}

    public function index(): View
    {
        $semesters = Semester::orderByDesc('start_date')->get();

        return view('admin.semesters.index', compact('semesters'));
    }

    public function update(UpdateSemesterNumberRequest $request, Semester $semester): RedirectResponse
    {
        $old = $semester->semester_number;

        $semester->update(['semester_number' => $request->validated('semester_number')]);

        $this->audit->record('semester.updated', "Set semester number for {$semester->cleanName()}", $semester, [
            'old' => $old, 'new' => $semester->semester_number,
        ]);

        return redirect()->route('admin.semesters.index')->with('success', "Updated {$semester->cleanName()}.");
    }
}
