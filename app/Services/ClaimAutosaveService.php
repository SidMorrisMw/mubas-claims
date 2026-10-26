<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\InvigilationType;
use App\Enums\SessionSource;
use App\Exceptions\ClaimOverlapException;
use App\Exceptions\FutureSessionException;
use App\Exceptions\NonTeachingOverrideException;
use App\Models\Claim;
use App\Models\SchoolClass;
use App\Models\Semester;
use Illuminate\Support\Carbon;

/**
 * Persists one autosave tick from the claim confirmation page. Sessions
 * (60+ per semester draft) are always updated by primary key, never
 * deleted/recreated; only the handful of duty rows are diffed for
 * deletion, since duties are the only rows a lecturer can actually remove
 * from this page. Duty fields are accepted even when incomplete (a
 * half-typed new row) — completeness is a submission-time (D2c) concern,
 * not an autosave one, so a partial row must never fail the whole save.
 */
class ClaimAutosaveService
{
    public function __construct(protected NonTeachingSessionGuard $guard) {}

    /**
     * @param  array{
     *     sessions?: array<int, array{id: int, confirmed: bool, note: ?string, override_reason?: ?string}>,
     *     student_counts?: array<string, int|string|null>,
     *     duties?: array<int, array{client_id: ?string, id: ?int, type: ?string, invigilation_type?: ?string, hours: mixed, description: ?string, date: ?string, script_count: ?int, evidence_path: ?string, evidence_filename: ?string}>,
     *     odel_sessions?: array<int, array{client_id: ?string, id: ?int, date: ?string, hours: mixed, module_code: ?string, module_name: ?string, class_code: ?string, description: ?string}>,
     *     lecturer_note?: ?string,
     * }  $payload
     * @return array{duties: array<int, array{client_id: ?string, id: int}>, odel_sessions: array<int, array{client_id: ?string, id: int}>} id assignments, so the client can attach real ids to newly-created rows
     */
    public function save(Claim $claim, array $payload): array
    {
        $this->assertDutiesNotClaimedElsewhere($claim, $payload);
        $this->saveSessions($claim, $payload['sessions'] ?? []);
        $this->saveStudentCounts($claim, $payload['student_counts'] ?? []);
        $dutyAssignments = $this->saveDuties($claim, $payload['duties'] ?? []);
        $odelAssignments = $this->saveOdelSessions($claim, $payload['odel_sessions'] ?? []);

        $claim->lecturer_note = $payload['lecturer_note'] ?? null;
        $claim->save();

        $claim->recalculateTotals();

        return ['duties' => $dutyAssignments, 'odel_sessions' => $odelAssignments];
    }

    /**
     * A semester claim sits beside monthly claims, so a dated duty already on
     * another live claim (same type, date, hours, sitting and ODeL flag) is
     * refused before anything is saved. Marking has no date and is not checked.
     *
     * @throws ClaimOverlapException
     */
    protected function assertDutiesNotClaimedElsewhere(Claim $claim, array $payload): void
    {
        if ($claim->period_type !== 'semester') {
            return;
        }

        $entries = collect($payload['duties'] ?? [])
            ->concat($claim->lecturer->teaches_odel
                ? collect($payload['odel_sessions'] ?? [])->map(fn ($entry) => $entry + ['type' => ActivityType::Other->value, 'is_odel' => true])
                : []);

        foreach ($entries as $entry) {
            if (filled($entry['date'] ?? null) && app(ClaimDraftService::class)->dutyEntryClaimed($claim, $entry)) {
                throw new ClaimOverlapException(
                    'A duty on '.Carbon::parse($entry['date'])->format('d M Y').' with the same type and hours is already on another of your claims. Remove it from this claim.'
                );
            }
        }
    }

    /**
     * Every row's new values are worked out first, so a rejected tick
     * (an in-period session without a reason) saves nothing.
     *
     * @param  array<int, array{id: int, confirmed: bool, note: ?string, override_reason?: ?string}>  $sessions
     *
     * @throws NonTeachingOverrideException|FutureSessionException
     */
    protected function saveSessions(Claim $claim, array $sessions): void
    {
        if (empty($sessions)) {
            return;
        }

        $rows = $claim->sessions()
            ->where('source', SessionSource::Timetable)
            ->whereIn('id', collect($sessions)->pluck('id'))
            ->get()
            ->keyBy('id');

        $updates = [];

        foreach ($sessions as $entry) {
            $row = $rows->get($entry['id']);

            if (! $row) {
                continue;
            }

            // Teaching that has not happened yet is never claimable. Ticking
            // one is refused; unticking is always allowed so it can be fixed.
            if ((bool) $entry['confirmed'] && $row->session_date?->gt(ClaimDay::today())) {
                throw new FutureSessionException(
                    "The session on {$row->session_date->format('d M Y')} has not happened yet, so it cannot be claimed."
                );
            }

            $updates[] = [$row, array_merge(
                ['lecturer_note' => filled($entry['note'] ?? null) ? $entry['note'] : null],
                $this->guard->resolveTick($row, (bool) $entry['confirmed'], $entry['override_reason'] ?? $row->override_reason),
            )];
        }

        foreach ($updates as [$row, $attributes]) {
            $row->update($attributes);
        }
    }

    /**
     * @param  array<string, int|string|null>  $counts  keyed "{class_code}|{module_code}"
     */
    protected function saveStudentCounts(Claim $claim, array $counts): void
    {
        foreach ($counts as $classKey => $count) {
            [$classCode, $moduleCode] = array_pad(explode('|', (string) $classKey, 2), 2, null);
            $value = ($count === '' || $count === null) ? null : (int) $count;

            $claim->sessions()
                ->where('source', SessionSource::Timetable)
                ->where('class_code', $classCode)
                ->where('module_code', $moduleCode)
                ->update(['student_count' => $value]);
        }
    }

    /**
     * @param  array<int, array{client_id: ?string, id: ?int, type: ?string, invigilation_type?: ?string, hours: mixed, description: ?string, date: ?string, script_count: ?int, evidence_path: ?string, evidence_filename: ?string}>  $duties
     * @return array<int, array{client_id: ?string, id: int}>
     */
    protected function saveDuties(Claim $claim, array $duties): array
    {
        $keptIds = collect($duties)->pluck('id')->filter()->values();

        $dutyQuery = $claim->sessions()->where('source', SessionSource::Manual);

        if ($keptIds->isNotEmpty()) {
            $dutyQuery->whereNotIn('id', $keptIds);
        }

        $dutyQuery->delete();

        $existing = $claim->sessions()
            ->where('source', SessionSource::Manual)
            ->whereIn('id', $keptIds)
            ->get()
            ->keyBy('id');

        $assignments = [];

        foreach ($duties as $duty) {
            $type = $duty['type'] ?: 'other';
            $isInvigilation = $type === ActivityType::Invigilation->value;

            $attributes = [
                'activity_type' => $type,
                // The sitting type is only meaningful for invigilation, so it
                // is ignored (and cleared) for every other activity type.
                'invigilation_type' => $isInvigilation
                    ? InvigilationType::tryFrom((string) ($duty['invigilation_type'] ?? ''))?->value
                    : null,
                'hours' => ($duty['hours'] ?? null) !== null && $duty['hours'] !== '' ? $duty['hours'] : 0,
                // Invigilation is described by its type, not a free-text note.
                'description' => $isInvigilation ? null : ($duty['description'] ?? null),
                'session_date' => $duty['date'] ?: null,
                'script_count' => $duty['script_count'] ?: null,
                'evidence_path' => $duty['evidence_path'] ?: null,
                'evidence_filename' => $duty['evidence_filename'] ?: null,
            ];

            // Marking is scripts and an optional note: no date, no module and
            // no typed hours (its hours are worked out for the whole claim).
            // An old row's typed hours are left alone until scripts replace
            // them, so the builder can still tell it needs re-entering.
            if ($type === ActivityType::Marking->value) {
                $attributes['session_date'] = null;
                $attributes['module_code'] = null;

                if ((int) ($duty['script_count'] ?? 0) > 0) {
                    $attributes['hours'] = 0;
                } else {
                    unset($attributes['hours']);
                }
            }

            $id = ! empty($duty['id']) ? $duty['id'] : null;

            if ($id && $existing->has($id)) {
                $existing->get($id)->update($attributes);
            } else {
                $session = $claim->sessions()->create($attributes + [
                    'source' => SessionSource::Manual,
                    'hours' => 0,
                    'confirmed' => true,
                ]);
                $id = $session->id;
            }

            $assignments[] = ['client_id' => $duty['client_id'] ?? null, 'id' => $id];
        }

        return $assignments;
    }

    /**
     * ODeL sessions are still source=manual, distinguished from an ordinary
     * duty by is_odel. Gated on the lecturer's HOD-set teaches_odel flag
     * here, not just in the UI — a payload can be posted directly, so
     * nothing is trusted from it if the flag isn't (or is no longer) set.
     * A lecturer who loses the flag mid-draft simply can't add or edit
     * these rows further; existing ones are left untouched rather than
     * deleted out from under them.
     *
     * @param  array<int, array{client_id: ?string, id: ?int, date: ?string, hours: mixed, module_code: ?string, module_name: ?string, class_code: ?string, description: ?string}>  $odelSessions
     * @return array<int, array{client_id: ?string, id: int}>
     */
    protected function saveOdelSessions(Claim $claim, array $odelSessions): array
    {
        if (! $claim->lecturer->teaches_odel) {
            return [];
        }

        $keptIds = collect($odelSessions)->pluck('id')->filter()->values();

        $query = $claim->sessions()->where('source', SessionSource::Manual)->where('is_odel', true);

        if ($keptIds->isNotEmpty()) {
            $query->whereNotIn('id', $keptIds);
        }

        $query->delete();

        $existing = $claim->sessions()
            ->where('source', SessionSource::Manual)
            ->where('is_odel', true)
            ->whereIn('id', $keptIds)
            ->get()
            ->keyBy('id');

        $assignments = [];

        foreach ($odelSessions as $entry) {
            $attributes = [
                'activity_type' => ActivityType::Other,
                'hours' => ($entry['hours'] ?? null) !== null && $entry['hours'] !== '' ? $entry['hours'] : 0,
                'description' => $entry['description'] ?? null,
                'session_date' => $entry['date'] ?: null,
                'module_code' => filled($entry['module_code'] ?? null) ? strtoupper(trim($entry['module_code'])) : null,
                'module_name' => $entry['module_name'] ?: null,
                'class_code' => $this->normalizeOdelClassCode($entry['class_code'] ?? null),
            ];

            $id = ! empty($entry['id']) ? $entry['id'] : null;

            if ($id && $existing->has($id)) {
                $existing->get($id)->update($attributes);
            } else {
                $session = $claim->sessions()->create($attributes + [
                    'source' => SessionSource::Manual,
                    'is_odel' => true,
                    'confirmed' => true,
                ]);
                $id = $session->id;
            }

            $assignments[] = ['client_id' => $entry['client_id'] ?? null, 'id' => $id];
        }

        return $assignments;
    }

    /**
     * An ODeL class is its regular class with an O added (BIS2 becomes
     * BIS2O), whatever case it was typed in. A plain class code that exists
     * in the synced data gets the O added here as well, so it can't be
     * saved as the regular class by mistake.
     */
    protected function normalizeOdelClassCode(?string $code): ?string
    {
        if (! filled($code)) {
            return null;
        }

        $code = strtoupper(trim($code));

        if (SchoolClass::whereRaw('upper(code) = ?', [$code])->exists()) {
            $code .= 'O';
        }

        return $code;
    }
}
