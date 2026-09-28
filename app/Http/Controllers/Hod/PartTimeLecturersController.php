<?php

namespace App\Http\Controllers\Hod;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hod\OnboardLecturerRequest;
use App\Models\TimetableLecturer;
use App\Models\User;
use App\Services\LecturerOnboardingService;
use Illuminate\Http\RedirectResponse;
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

    /**
     * The onboarding form — pre-filled and read-only for a known timetable
     * record, or blank (the lecturer isn't in the timetable system yet)
     * when $username is omitted. If the record already has an account,
     * there's nothing to onboard — send the HOD straight to its state
     * instead of a form that would just duplicate it.
     */
    public function create(Request $request, ?string $username = null): View|RedirectResponse
    {
        $timetableRecord = $username ? $this->findOwnDepartmentRecord($request, $username) : null;

        if ($timetableRecord) {
            $existing = User::where('timetable_username', $timetableRecord->username)->first();

            if ($existing) {
                return redirect()->route('hod.lecturers.show', $existing);
            }
        }

        return view('hod.lecturers.onboard', ['timetableRecord' => $timetableRecord]);
    }

    public function store(OnboardLecturerRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $timetableRecord = filled($data['timetable_username'] ?? null)
            ? $this->findOwnDepartmentRecord($request, $data['timetable_username'])
            : null;

        if ($timetableRecord) {
            $existing = User::where('timetable_username', $timetableRecord->username)->first();

            if ($existing) {
                return redirect()->route('hod.lecturers.show', $existing);
            }
        }

        $lecturer = $this->onboarding->onboard($request->user(), $timetableRecord, $data);

        return redirect()->route('hod.lecturers.show', $lecturer)->with('lecturer_onboarded', true);
    }

    public function show(Request $request, User $lecturer): View
    {
        abort_unless($lecturer->isLecturer(), 404);
        abort_unless($lecturer->department_code === $request->user()->department_code, 403);

        return view('hod.lecturers.show', ['lecturer' => $lecturer]);
    }

    public function resendInvite(Request $request, User $lecturer): RedirectResponse
    {
        abort_unless($lecturer->isLecturer(), 404);
        abort_unless($lecturer->department_code === $request->user()->department_code, 403);

        $this->onboarding->resendInvite($lecturer);

        return redirect()->route('hod.lecturers.show', $lecturer)->with('invite_resent', true);
    }

    public function updateTeachesOdel(Request $request, User $lecturer): RedirectResponse
    {
        abort_unless($lecturer->isLecturer(), 404);
        abort_unless($lecturer->department_code === $request->user()->department_code, 403);

        $this->onboarding->setTeachesOdel($lecturer, $request->boolean('teaches_odel'));

        return redirect()->route('hod.lecturers.show', $lecturer)->with('teaches_odel_updated', true);
    }

    /**
     * Re-verified from scratch rather than trusted from the request — the
     * only thing standing between a HOD and onboarding into another
     * department is this lookup being scoped to their own.
     */
    protected function findOwnDepartmentRecord(Request $request, string $username): TimetableLecturer
    {
        $record = TimetableLecturer::where('username', $username)
            ->where('department_code', $request->user()->department_code)
            ->first();

        abort_unless($record, 404);

        return $record;
    }
}
