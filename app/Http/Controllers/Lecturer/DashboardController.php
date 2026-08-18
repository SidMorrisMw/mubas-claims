<?php

namespace App\Http\Controllers\Lecturer;

use App\Http\Controllers\Controller;
use App\Services\LecturerDashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class DashboardController extends Controller
{
    protected const REFRESH_MAX_ATTEMPTS = 5;

    protected const REFRESH_DECAY_SECONDS = 3600;

    public function __construct(protected LecturerDashboardService $dashboard) {}

    public function index(Request $request): View
    {
        return view('lecturer.dashboard', [
            'data' => $this->dashboard->build($request->user()),
        ]);
    }

    public function refresh(Request $request): RedirectResponse
    {
        $key = 'timetable-refresh:'.$request->user()->id;

        if (RateLimiter::tooManyAttempts($key, self::REFRESH_MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return redirect()->route('lecturer.dashboard')->with(
                'timetable_notice',
                "You've reached the refresh limit for now. Try again in about {$minutes} minute(s)."
            );
        }

        RateLimiter::hit($key, self::REFRESH_DECAY_SECONDS);

        $data = $this->dashboard->build($request->user(), fresh: true);

        return redirect()->route('lecturer.dashboard')->with(
            $data->refreshFailed ? 'timetable_notice' : 'timetable_success',
            $data->refreshFailed
                ? "We couldn't reach the timetable system just now. You're seeing the last known version."
                : 'Your timetable has been refreshed.'
        );
    }
}
