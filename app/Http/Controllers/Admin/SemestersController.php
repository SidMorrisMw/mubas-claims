<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSemesterNumberRequest;
use App\Models\Semester;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SemestersController extends Controller
{
    public function index(): View
    {
        $semesters = Semester::orderByDesc('start_date')->get();

        return view('admin.semesters.index', compact('semesters'));
    }

    public function update(UpdateSemesterNumberRequest $request, Semester $semester): RedirectResponse
    {
        $semester->update(['semester_number' => $request->validated('semester_number')]);

        return redirect()->route('admin.semesters.index')->with('success', "Updated {$semester->cleanName()}.");
    }
}
