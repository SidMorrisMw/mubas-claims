<?php

namespace App\Services;

use App\Enums\InvigilationType;
use Illuminate\Support\Collection;

/**
 * Mirrors the claim builder's client-side "can I continue" rules as a
 * single testable PHP source of truth: at least one confirmed session or
 * duty, a student count for every class, and valid hours + description on
 * every duty. The live page enforces this in JS for instant feedback; this
 * is the same rule available server-side (e.g. for D2c to re-validate
 * before ever trusting a submission).
 */
class ClaimReadinessChecker
{
    /**
     * @param  Collection<int, array<string, mixed>>  $confirmedSessions
     * @param  Collection<int, array{class_code: string, module_code: string}>  $classes  distinct classes derived from confirmed sessions
     * @param  array<string, int|string|null>  $studentCounts  keyed "{class_code}|{module_code}"
     * @param  Collection<int, array{hours: mixed, description: mixed, type?: ?string, invigilation_type?: ?string, script_count?: mixed, date?: mixed}>  $duties
     * @param  int  $sessionsNeedingReason  ticked sessions in a non-teaching period with no reason
     * @param  float|null  $totalHours  the claim's worked-out total when known; at or below zero means nothing to pay
     * @return array<int, string> human-readable missing requirements; empty means ready
     */
    public function missingRequirements(Collection $confirmedSessions, Collection $classes, array $studentCounts, Collection $duties, int $sessionsNeedingReason = 0, ?float $totalHours = null): array
    {
        $missing = [];

        if ($confirmedSessions->isEmpty() && $duties->isEmpty()) {
            $missing[] = 'Confirm at least one session, or add a duty.';
        } elseif ($totalHours !== null && $totalHours <= 0) {
            $missing[] = 'This claim has no hours to pay yet. Add the hours, scripts or sessions you are claiming for.';
        }

        if ($sessionsNeedingReason > 0) {
            $missing[] = 'Give a reason for each session on a non-teaching day, or untick it.';
        }

        foreach ($classes as $class) {
            $key = "{$class['class_code']}|{$class['module_code']}";
            $value = $studentCounts[$key] ?? null;

            if ($value === null || $value === '') {
                $missing[] = "Enter a student count for {$class['class_code']} ({$class['module_code']}).";
            }
        }

        foreach ($duties as $index => $duty) {
            $n = $index + 1;
            $type = $duty['type'] ?? null;

            // Marking is paid from its scripts, never from typed hours. A row
            // with hours but no scripts is an old one that must be re-entered.
            // Invigilation is dated hours with a sitting type.
            if ($type === 'marking') {
                if ((int) ($duty['script_count'] ?? 0) <= 0) {
                    $missing[] = (float) ($duty['hours'] ?? 0) > 0
                        ? "Duty {$n}: Re-enter this marking as a number of scripts."
                        : "Duty {$n}: enter the number of scripts marked.";
                }

                continue;
            }

            if ($type === 'invigilation') {
                if (empty($duty['hours']) || (float) $duty['hours'] <= 0) {
                    $missing[] = "Duty {$n}: enter the hours worked.";
                }

                if (blank($duty['date'] ?? null)) {
                    $missing[] = "Duty {$n}: add the date you invigilated.";
                }

                if (InvigilationType::tryFrom((string) ($duty['invigilation_type'] ?? '')) === null) {
                    $missing[] = "Duty {$n}: Choose the type of invigilation.";
                }

                continue;
            }

            if (empty($duty['hours']) || (float) $duty['hours'] <= 0) {
                $missing[] = "Duty {$n}: enter the hours worked.";
            }

            if (empty($duty['description'])) {
                $missing[] = "Duty {$n}: add a description.";
            }
        }

        return $missing;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $confirmedSessions
     * @param  Collection<int, array{class_code: string, module_code: string}>  $classes
     * @param  array<string, int|string|null>  $studentCounts
     * @param  Collection<int, array{hours: mixed, description: mixed}>  $duties
     */
    public function isReady(Collection $confirmedSessions, Collection $classes, array $studentCounts, Collection $duties, int $sessionsNeedingReason = 0, ?float $totalHours = null): bool
    {
        return empty($this->missingRequirements($confirmedSessions, $classes, $studentCounts, $duties, $sessionsNeedingReason, $totalHours));
    }
}
