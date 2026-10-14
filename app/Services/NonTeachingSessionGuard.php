<?php

namespace App\Services;

use App\Enums\SessionSource;
use App\Exceptions\NonTeachingOverrideException;
use App\Models\Claim;
use App\Models\ClaimSession;
use App\Models\NonTeachingPeriod;
use Illuminate\Support\Collection;

/**
 * The one rule for timetable sessions that fall in a non-teaching period:
 * they can only be ticked with a reason ("I taught this session"). Called
 * from autosave and from submission so neither can be bypassed by posting
 * a payload directly. Applies to source = timetable only; ODeL sessions
 * and extra duties are never touched.
 */
class NonTeachingSessionGuard
{
    protected const MAX_REASON_LENGTH = 255;

    public function __construct(protected NonTeachingPeriods $periods) {}

    public function periodFor(ClaimSession $session): ?NonTeachingPeriod
    {
        if ($session->source !== SessionSource::Timetable || $session->session_date === null) {
            return null;
        }

        return $this->periods->forDate($session->session_date);
    }

    /**
     * The values to store for one tick or untick. Never unticks anything:
     * a session that is already ticked in a period with no reason stays
     * ticked, flagged, and is stopped later at submission.
     *
     * @return array{confirmed: bool, override_reason: ?string, override_period_name: ?string}
     *
     * @throws NonTeachingOverrideException
     */
    public function resolveTick(ClaimSession $row, bool $confirmed, ?string $reason): array
    {
        $period = $this->periodFor($row);

        if ($period === null || ! $confirmed) {
            return ['confirmed' => $confirmed, 'override_reason' => null, 'override_period_name' => null];
        }

        $reason = trim((string) $reason);

        if (mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            throw new NonTeachingOverrideException('Keep the reason to 255 characters or less.');
        }

        if ($reason === '') {
            if ($row->confirmed) {
                return ['confirmed' => true, 'override_reason' => null, 'override_period_name' => null];
            }

            throw new NonTeachingOverrideException(
                "{$period->name} is a non-teaching period. Give a reason to claim this session."
            );
        }

        return ['confirmed' => true, 'override_reason' => $reason, 'override_period_name' => $period->name];
    }

    /**
     * Ticked timetable sessions in a period that have no reason yet.
     *
     * @return Collection<int, ClaimSession>
     */
    public function missingReason(Claim $claim): Collection
    {
        $claim->loadMissing('sessions');

        return $claim->sessions
            ->filter(fn (ClaimSession $s) => $s->source === SessionSource::Timetable
                && $s->confirmed
                && blank($s->override_reason)
                && $this->periodFor($s) !== null)
            ->values();
    }

    /**
     * Run inside the submission transaction. Clears an override left on a
     * session that is no longer in any period, and refuses the claim if a
     * ticked in-period session still has no reason.
     *
     * @throws NonTeachingOverrideException
     */
    public function assertSubmittable(Claim $claim): void
    {
        $sessions = $claim->sessions()
            ->where('source', SessionSource::Timetable)
            ->where('confirmed', true)
            ->get();

        $missing = 0;

        foreach ($sessions as $session) {
            if ($this->periodFor($session) === null) {
                if ($session->override_reason !== null || $session->override_period_name !== null) {
                    $session->update(['override_reason' => null, 'override_period_name' => null]);
                }

                continue;
            }

            if (blank($session->override_reason)) {
                $missing++;
            }
        }

        if ($missing > 0) {
            throw new NonTeachingOverrideException(
                $missing === 1
                    ? 'One session falls on a non-teaching day and needs a reason. Add a reason or untick it, then submit again.'
                    : "{$missing} sessions fall on non-teaching days and need a reason. Add a reason or untick them, then submit again."
            );
        }
    }
}
