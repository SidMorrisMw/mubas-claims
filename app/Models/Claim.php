<?php

namespace App\Models;

use App\Enums\ApprovalStage;
use App\Enums\ClaimStatus;
use App\Enums\Qualification;
use App\Exceptions\NoApplicableRateException;
use App\Observers\ClaimObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(ClaimObserver::class)]
#[Fillable([
    'lecturer_id', 'period_type', 'period_start', 'period_end', 'period_label', 'status',
    'qualification_snapshot', 'rate_snapshot', 'bank_name_snapshot', 'bank_branch_snapshot',
    'account_number_snapshot', 'account_holder_name_snapshot',
    'total_hours', 'total_amount', 'lecturer_note', 'reference', 'submitted_at',
])]
class Claim extends Model
{
    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'status' => ClaimStatus::class,
            'qualification_snapshot' => Qualification::class,
            'rate_snapshot' => 'decimal:2',
            'total_hours' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
        ];
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClaimSession::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ClaimApproval::class);
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', ClaimStatus::Draft);
    }

    public function scopeSubmitted(Builder $query): Builder
    {
        return $query->where('status', ClaimStatus::Submitted);
    }

    public function scopeHodApproved(Builder $query): Builder
    {
        return $query->where('status', ClaimStatus::HodApproved);
    }

    public function scopeDeanApproved(Builder $query): Builder
    {
        return $query->where('status', ClaimStatus::DeanApproved);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('status', ClaimStatus::Paid);
    }

    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('status', ClaimStatus::Rejected);
    }

    /**
     * A HOD's queue: submitted claims from their own department, still
     * carrying a pending (undecided) hod-stage approval row. Scoped here
     * — not just in the controller — so a HOD can never list, and by the
     * same shape of query never open, a claim outside their department.
     */
    public function scopeAwaitingHodDecision(Builder $query, User $hod): Builder
    {
        return $query
            ->where('status', ClaimStatus::Submitted)
            ->whereHas('lecturer', fn (Builder $q) => $q->where('department_code', $hod->department_code))
            ->whereHas('approvals', fn (Builder $q) => $q->where('stage', ApprovalStage::Hod)->whereNull('decision'));
    }

    /**
     * Claims this HOD has personally decided (approved or rejected) —
     * "claims I have processed," their decision history.
     */
    public function scopeDecidedByHod(Builder $query, User $hod): Builder
    {
        return $query->whereHas(
            'approvals',
            fn (Builder $q) => $q->where('stage', ApprovalStage::Hod)
                ->where('approver_id', $hod->id)
                ->whereNotNull('decision')
        );
    }

    /**
     * Only a draft or a rejected (and therefore revisable) claim can have
     * its sessions or snapshots changed.
     */
    public function isEditable(): bool
    {
        return in_array($this->status, [ClaimStatus::Draft, ClaimStatus::Rejected], true);
    }

    /**
     * The same "type|start|end|label" key the period picker produces —
     * reconstructed from persisted fields so a dashboard "Continue" link
     * can send a lecturer straight back into confirmSessions() without
     * needing the original picker request.
     */
    public function periodKey(): string
    {
        return implode('|', [
            $this->period_type,
            $this->period_start->toDateString(),
            $this->period_end->toDateString(),
            $this->period_label ?? '',
        ]);
    }

    /**
     * Recompute total_hours/total_amount from confirmed sessions, using the
     * lecturer's current qualification and today's applicable rate as a
     * live preview of what submission would snapshot. Only valid while the
     * claim is still editable — ClaimObserver blocks this once it isn't.
     *
     * @throws NoApplicableRateException if the lecturer has
     *                                   no qualification set, or no rate applies — never silently zero.
     */
    public function recalculateTotals(): void
    {
        $confirmedHours = (float) $this->sessions()->where('confirmed', true)->sum('hours');

        $qualification = $this->lecturer->qualification
            ?? throw new NoApplicableRateException(
                "Lecturer #{$this->lecturer_id} has no qualification set — cannot resolve an hourly rate."
            );

        $ratePerHour = HourlyRate::resolveRatePerHourOrFail($qualification, now());

        $this->total_hours = $confirmedHours;
        $this->total_amount = round($confirmedHours * (float) $ratePerHour, 2);
        $this->save();
    }
}
