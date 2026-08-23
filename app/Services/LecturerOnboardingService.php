<?php

namespace App\Services;

use App\Models\TimetableLecturer;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Search and listing for HOD onboarding of part-time lecturers. The
 * timetable API's part_timer flag is unreliable — verified part-timers
 * have shown up as false — so search never filters on it. Only the HOD
 * actually knows who they contracted; this just helps them find the
 * record and see who already has access.
 */
class LecturerOnboardingService
{
    /**
     * Every timetable_lecturers row in the HOD's own department, optionally
     * narrowed by name or username, each paired with the system account
     * already linked to it (if any).
     *
     * @return Collection<int, array{record: TimetableLecturer, account: ?User}>
     */
    public function search(User $hod, ?string $query): Collection
    {
        $records = TimetableLecturer::query()
            ->where('department_code', $hod->department_code)
            ->when(filled($query), fn ($builder) => $builder->where(
                fn ($inner) => $inner
                    ->where('teacher_name', 'like', '%'.$query.'%')
                    ->orWhere('username', 'like', '%'.$query.'%')
            ))
            ->orderBy('teacher_name')
            ->get();

        $accounts = User::query()
            ->whereIn('timetable_username', $records->pluck('username'))
            ->get()
            ->keyBy('timetable_username');

        return $records->map(fn (TimetableLecturer $record) => [
            'record' => $record,
            'account' => $accounts->get($record->username),
        ]);
    }

    /**
     * The part-time lecturers this HOD has personally onboarded — their
     * record of who they've given system access to.
     */
    public function onboardedList(User $hod): Collection
    {
        return $hod->onboardedLecturers()
            ->withCount('claims')
            ->orderByDesc('created_at')
            ->get();
    }
}
