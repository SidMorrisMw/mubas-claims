<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Mail\ClaimDeadlineReminderMail;
use App\Models\AppSetting;
use App\Models\AuditEntry;
use App\Models\TimetableLecturer;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The monthly submission nudge. The claim form says forms reach the Registrar
 * by a day of the month (the claim deadline day), so in the month after M a
 * lecturer who taught in M but has no live claim for it is nudged: a banner
 * on their dashboard from the 1st, and two emails (one from 7 days before
 * the deadline, one from 2 days before, each sent once). Nothing is blocked; this only informs.
 *
 * M is the previous calendar month in Blantyre time. Eligibility reads only
 * cached or last-known timetable sessions, so no code path here calls the
 * timetable API.
 */
class ClaimDeadlineNudge
{
    public const ACTION = 'claim.deadline_reminded';

    /**
     * Reminder name => [earliest, latest] days before the deadline day it may
     * go out. Each is sent once, on the first run inside its window.
     */
    public const WINDOWS = ['first' => [7, 3], 'final' => [2, 0]];

    public function __construct(
        protected TimetableApiClient $client,
        protected ClaimSessionExpander $expander,
        protected ClaimOverlapGuard $overlapGuard,
        protected NonTeachingPeriods $nonTeaching,
        protected ClaimDecisionService $decisions,
        protected AuditLog $audit,
    ) {}

    /**
     * The month being nudged about: the one before today's.
     *
     * @return array{start: Carbon, end: Carbon, label: string, key: string}
     */
    public function month(?CarbonInterface $today = null): array
    {
        $today ??= ClaimDay::today();
        $start = Carbon::parse($today->toDateString())->startOfMonth()->subMonthNoOverflow();

        return [
            'start' => $start,
            'end' => $start->copy()->endOfMonth(),
            'label' => $start->format('F Y'),
            'key' => $start->format('Y-m'),
        ];
    }

    /** The deadline day in today's month (1 to 28, so it always exists). */
    public function deadline(?CarbonInterface $today = null): Carbon
    {
        $today ??= ClaimDay::today();

        return Carbon::parse($today->toDateString())->startOfMonth()->addDays(AppSetting::claimDeadlineDay() - 1);
    }

    /**
     * Whether the lecturer should be nudged about last month: an active
     * lecturer linked to the timetable, with at least one claimable session
     * in the month (from stored sessions only) and no live claim, monthly or
     * semester, whose dates touch the month. A live claim is any that is not
     * rejected or archived. With no live claim touching the month, none of
     * its sessions is already claimed.
     */
    public function isEligible(User $lecturer, ?CarbonInterface $today = null): bool
    {
        if (! $lecturer->isLecturer() || ! $lecturer->isActive() || blank($lecturer->timetable_username)) {
            return false;
        }

        $username = trim($lecturer->timetable_username);

        if (! TimetableLecturer::where('username', $username)->exists()) {
            return false;
        }

        $month = $this->month($today);

        $covered = $this->overlapGuard->blocking($lecturer)
            ->whereDate('period_start', '<=', $month['end']->toDateString())
            ->whereDate('period_end', '>=', $month['start']->toDateString())
            ->exists();

        if ($covered) {
            return false;
        }

        $known = $this->client->lastKnownSessions($username);

        if ($known === null) {
            return false;
        }

        return $this->expander->expand($username, $month['start'], $month['end'], $known['sessions'])
            ->contains(fn (array $s) => $s['window_known'] && $this->nonTeaching->forDate($s['session_date']) === null);
    }

    /** Where "Start claim" goes: the sessions step with last month preselected. */
    public function startUrl(array $month): string
    {
        return route('lecturer.claims.sessions', [
            'period' => "monthly|{$month['start']->toDateString()}|{$month['end']->toDateString()}|{$month['label']}",
        ]);
    }

    /**
     * What the dashboard banner shows, or null for no banner. Any failure
     * hides the banner rather than breaking the dashboard.
     *
     * @return ?array{month: string, deadline: string, late: bool, url: string}
     */
    public function bannerFor(User $lecturer, ?CarbonInterface $today = null): ?array
    {
        try {
            $today ??= ClaimDay::today();

            if (! $this->isEligible($lecturer, $today)) {
                return null;
            }

            $month = $this->month($today);
            $deadline = $this->deadline($today);

            return [
                'month' => $month['label'],
                'deadline' => $deadline->format('j F Y'),
                'late' => $today->toDateString() > $deadline->toDateString(),
                'url' => $this->startUrl($month),
            ];
        } catch (Throwable $e) {
            Log::warning('Claim deadline banner skipped.', ['lecturer_id' => $lecturer->id, 'message' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Which reminder may go out today ('first' or 'final'), if any: the one
     * whose window holds today. The first runs from 7 to 3 days before the
     * deadline day, the final from 2 days before up to the deadline day
     * itself; after it nothing goes out (the banner covers late). Days before
     * the 1st are skipped, because the month is not over yet.
     */
    public function reminderDue(?CarbonInterface $today = null): ?string
    {
        $today ??= ClaimDay::today();
        $deadline = $this->deadline($today);
        $firstOfMonth = $deadline->copy()->startOfMonth();
        $day = $today->toDateString();

        foreach (self::WINDOWS as $name => [$earliest, $latest]) {
            $from = $deadline->copy()->subDays($earliest);
            $from = $from->lt($firstOfMonth) ? $firstOfMonth : $from;

            if ($day >= $from->toDateString() && $day <= $deadline->copy()->subDays($latest)->toDateString()) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Who would be emailed today, without sending anything.
     *
     * @return Collection<int, array{lecturer: User, which: string, month: array, deadline: Carbon}>
     */
    public function plan(?CarbonInterface $today = null): Collection
    {
        $today ??= ClaimDay::today();
        $which = $this->reminderDue($today);

        if ($which === null) {
            return collect();
        }

        $month = $this->month($today);
        $deadline = $this->deadline($today);

        return User::query()
            ->where('role', UserRole::Lecturer)
            ->whereNotNull('timetable_username')
            ->orderBy('id')
            ->get()
            ->filter(fn (User $u) => $this->isEligible($u, $today) && ! $this->alreadyReminded($u, $month['key'], $which))
            ->map(fn (User $u) => ['lecturer' => $u, 'which' => $which, 'month' => $month, 'deadline' => $deadline])
            ->values();
    }

    /**
     * Sends a plan. A failed send is logged and skipped, and not recorded,
     * so a hand run later the same day tries it again.
     *
     * @param  Collection<int, array{lecturer: User, which: string, month: array, deadline: Carbon}>  $plan
     * @return int emails sent
     */
    public function send(Collection $plan): int
    {
        $sent = 0;

        foreach ($plan as $item) {
            /** @var User $lecturer */
            $lecturer = $item['lecturer'];

            // Re-checked here so two overlapping runs cannot double-send.
            if ($this->alreadyReminded($lecturer, $item['month']['key'], $item['which'])) {
                continue;
            }

            $mail = new ClaimDeadlineReminderMail($lecturer, $item['month']['label'], $item['deadline']->format('j F Y'), $item['which'] === 'final', $this->startUrl($item['month']));

            if (! $this->decisions->send($lecturer->email, $mail, 'claim deadline reminder')) {
                continue;
            }

            $this->audit->record(self::ACTION, "Reminded about the {$item['month']['label']} claim ({$item['which']} reminder)", $lecturer, [
                'period' => $item['month']['key'],
                'which' => $item['which'],
            ]);

            $sent++;
        }

        return $sent;
    }

    protected function alreadyReminded(User $lecturer, string $periodKey, string $which): bool
    {
        return AuditEntry::query()
            ->where('action', self::ACTION)
            ->where('subject_type', User::class)
            ->where('subject_id', $lecturer->id)
            ->get(['meta'])
            ->contains(fn (AuditEntry $e) => ($e->meta['period'] ?? null) === $periodKey && ($e->meta['which'] ?? null) === $which);
    }
}
