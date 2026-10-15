<?php

namespace App\Models;

use App\Enums\ApprovalStage;
use App\Casts\EncryptedBankField;
use App\Enums\ClaimStatus;
use App\Enums\Qualification;
use App\Enums\SessionSource;
use App\Exceptions\NoApplicableRateException;
use App\Observers\ClaimObserver;
use App\Services\ClaimTotalCalculator;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

#[ObservedBy(ClaimObserver::class)]
#[Fillable([
    'lecturer_id', 'period_type', 'period_start', 'period_end', 'period_label', 'status',
    'qualification_snapshot', 'rate_snapshot', 'scripts_per_hour_snapshot', 'bank_name_snapshot', 'bank_branch_snapshot',
    'account_number_snapshot', 'account_holder_name_snapshot',
    'total_hours', 'total_amount', 'lecturer_note', 'reference', 'submitted_at', 'paid_at', 'archived_at',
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
            'scripts_per_hour_snapshot' => 'integer',
            'total_hours' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'paid_at' => 'datetime',
            'archived_at' => 'datetime',
            'account_number_snapshot' => EncryptedBankField::class,
            'account_holder_name_snapshot' => EncryptedBankField::class,
        ];
    }

    /**
     * What a lecturer sees in their own lists and counts: nothing they have
     * removed, and no returned claim that a newer blocking claim for an
     * overlapping period has replaced (worked out here, at read time, so it
     * also covers claims that existed before archiving did). Reviewers and
     * totals never use this.
     */
    public function scopeVisibleToLecturer(Builder $query): Builder
    {
        return $query->whereNull('claims.archived_at')->where(function (Builder $q) {
            $q->where('claims.status', '!=', ClaimStatus::Rejected->value)
                ->orWhereNotExists(function ($sub) {
                    $sub->selectRaw('1')->from('claims as newer')
                        ->whereColumn('newer.lecturer_id', 'claims.lecturer_id')
                        ->whereColumn('newer.id', '!=', 'claims.id')
                        ->where('newer.status', '!=', ClaimStatus::Rejected->value)
                        ->whereNull('newer.archived_at')
                        ->whereColumn('newer.period_start', '<=', 'claims.period_end')
                        ->whereColumn('newer.period_end', '>=', 'claims.period_start')
                        ->where(function ($later) {
                            $later->whereColumn('newer.created_at', '>', 'claims.created_at')
                                ->orWhere(fn ($tie) => $tie->whereColumn('newer.created_at', 'claims.created_at')->whereColumn('newer.id', '>', 'claims.id'));
                        });
                });
        });
    }

    /** Whether this claim has dropped out of the lecturer's lists (removed, or replaced). */
    public function isHiddenFromLecturer(): bool
    {
        return ! static::query()->visibleToLecturer()->whereKey($this->id)->exists();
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

    /**
     * The Finance approval that recorded the payment reference. Null for a
     * claim paid before references existed, or one that is not paid.
     */
    public function paymentApproval(): HasOne
    {
        // The constraints go inside ofMany so "latest" is chosen among the
        // Finance rows with a reference, not among every approval.
        return $this->hasOne(ClaimApproval::class)
            ->ofMany(
                ['decided_at' => 'max', 'id' => 'max'],
                fn ($query) => $query->where('stage', ApprovalStage::Finance)->whereNotNull('payment_reference')
            );
    }

    public function paymentReference(): ?string
    {
        return $this->paymentApproval?->payment_reference;
    }

    /**
     * Manually entered duties (marking, invigilation, consultation, other),
     * excluding ODeL sessions. Requires sessions to already be loaded.
     *
     * @return Collection<int, ClaimSession>
     */
    public function duties(): Collection
    {
        return $this->sessions
            ->where('source', SessionSource::Manual)
            ->where('is_odel', false)
            ->sortBy('id')
            ->values();
    }

    /**
     * Manually entered ODeL contact sessions. Only ever non-empty for a
     * lecturer the HOD has flagged teaches_odel. Requires sessions to
     * already be loaded.
     *
     * @return Collection<int, ClaimSession>
     */
    public function odelSessions(): Collection
    {
        return $this->sessions
            ->where('source', SessionSource::Manual)
            ->where('is_odel', true)
            ->sortBy('id')
            ->values();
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
     * Dean/Finance have their own visibility rule (school-wide, and
     * unrestricted respectively) but share the same "pending at this
     * stage" check via wherePendingAt().
     */
    public function scopeAwaitingHodDecision(Builder $query, User $hod): Builder
    {
        return $query
            ->where('status', ClaimStatus::Submitted)
            ->whereHas('lecturer', fn (Builder $q) => $q->where('department_code', $hod->department_code))
            ->wherePendingAt(ApprovalStage::Hod);
    }

    /**
     * A Dean's queue: hod_approved claims from lecturers whose department
     * belongs to their school, still carrying a pending dean-stage
     * approval row. The join is lecturer.department_code ->
     * departments.school_code -> the Dean's own school_code — scoped here,
     * not just in the controller, for the same reason as the HOD's queue:
     * a Dean must never open another school's claim by guessing a URL.
     */
    public function scopeAwaitingDeanDecision(Builder $query, User $dean): Builder
    {
        return $query
            ->where('status', ClaimStatus::HodApproved)
            ->whereHas('lecturer', fn (Builder $q) => $q->whereIn('department_code',
                Department::where('school_code', $dean->school_code)->pluck('code')
            ))
            ->wherePendingAt(ApprovalStage::Dean);
    }

    /**
     * Finance's queue: every dean_approved claim, across every school —
     * unlike HOD/Dean, payment processing isn't organised by academic
     * unit, so there is deliberately no department/school filter here.
     */
    public function scopeAwaitingFinanceDecision(Builder $query): Builder
    {
        return $query
            ->where('status', ClaimStatus::DeanApproved)
            ->wherePendingAt(ApprovalStage::Finance);
    }

    /**
     * True for any claim currently carrying a pending (undecided) approval
     * row at the given stage — the part of "awaiting decision" that's
     * identical regardless of who's asking.
     */
    public function scopeWherePendingAt(Builder $query, ApprovalStage $stage): Builder
    {
        return $query->whereHas('approvals', fn (Builder $q) => $q->where('stage', $stage)->whereNull('decision'));
    }

    /**
     * Claims a given approver has personally decided (approved or
     * rejected) at a given stage — "claims I have processed," their
     * decision history. Unlike the queue, this needs no role-specific
     * visibility rule: approver_id already identifies exactly who decided.
     */
    public function scopeDecidedByAt(Builder $query, ApprovalStage $stage, User $approver): Builder
    {
        return $query->whereHas(
            'approvals',
            fn (Builder $q) => $q->where('stage', $stage)
                ->where('approver_id', $approver->id)
                ->whereNotNull('decision')
        );
    }

    /**
     * The search text as it is actually used: trimmed and capped at 100
     * characters. Empty means no search.
     */
    public static function searchTerm(?string $term): string
    {
        return trim(mb_substr((string) $term, 0, 100));
    }

    /**
     * A LIKE pattern for the text, lower-cased, with the wildcards and the
     * escape character made literal.
     */
    public static function likePattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
    }

    /**
     * The lecturer's own claims only ever need a reference or period
     * match, so this is narrower than scopeSearch(): no names, approval
     * IDs or payment references.
     */
    public function scopeSearchOwn(Builder $query, ?string $term): Builder
    {
        $term = static::searchTerm($term);

        if ($term === '') {
            return $query;
        }

        $like = static::likePattern($term);

        return $query->where(fn (Builder $q) => $q
            ->whereRaw("LOWER(claims.reference) LIKE ? ESCAPE '!'", [$like])
            ->orWhereRaw("LOWER(claims.period_label) LIKE ? ESCAPE '!'", [$like]));
    }

    /**
     * Narrows an already role-scoped query to claims matching the text, by
     * partial, case-insensitive match on the lecturer's name, the claim
     * reference, an approval ID or the payment reference. LIKE wildcards in
     * the text are literal. It only ever adds a condition, so it can never
     * widen what the underlying scope allows.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = static::searchTerm($term);

        if ($term === '') {
            return $query;
        }

        $like = static::likePattern($term);
        $match = fn (string $column) => "LOWER({$column}) LIKE ? ESCAPE '!'";

        return $query->where(function (Builder $q) use ($like, $match) {
            $q->whereRaw($match('claims.reference'), [$like])
                ->orWhereHas('lecturer', fn (Builder $l) => $l->whereRaw($match('users.name'), [$like]))
                ->orWhereHas('approvals', fn (Builder $a) => $a->where(
                    fn (Builder $x) => $x->whereRaw($match('claim_approvals.reference'), [$like])
                        ->orWhereRaw($match('claim_approvals.payment_reference'), [$like])
                ));
        });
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
        $qualification = $this->lecturer->qualification
            ?? throw new NoApplicableRateException(
                "Lecturer #{$this->lecturer_id} has no qualification set — cannot resolve an hourly rate."
            );

        $ratePerHour = HourlyRate::resolveRatePerHourOrFail($qualification, now());

        $calculator = app(ClaimTotalCalculator::class);
        $totals = $calculator->forClaim($this, $ratePerHour, $calculator->scriptsPerHourFor($this));

        $this->total_hours = $totals['total_hours'];
        $this->total_amount = $totals['total_amount'];
        $this->save();
    }
}
