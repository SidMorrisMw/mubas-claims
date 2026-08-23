<?php

namespace App\Http\Controllers\Hod;

use App\Http\Controllers\Controller;
use App\Services\LecturerOnboardingService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PartTimeLecturersController extends Controller
{
    public function __construct(protected LecturerOnboardingService $onboarding) {}

    public function search(Request $request): View
    {
        $query = trim((string) $request->query('q', ''));

        return view('hod.lecturers.search', [
            'results' => $this->onboarding->search($request->user(), $query ?: null),
            'query' => $query,
        ]);
    }

    public function onboarded(Request $request): View
    {
        return view('hod.lecturers.onboarded', [
            'lecturers' => $this->onboarding->onboardedList($request->user()),
        ]);
    }
}
