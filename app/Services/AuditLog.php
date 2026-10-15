<?php

namespace App\Services;

use App\Models\AuditEntry;
use App\Models\Claim;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * Who changed what, for the admin Audit log page. Only ids and plain
 * old/new values go in meta; anything that looks like a secret is dropped
 * here as a last line of defence.
 */
class AuditLog
{
    public const PER_PAGE = 25;

    /** Filter groups on the page: key => [label, action prefix]. */
    public const GROUPS = [
        'rate' => ['Hourly rates', 'rate.'],
        'settings' => ['Settings', 'settings.'],
        'semester' => ['Semesters', 'semester.'],
        'holiday' => ['Non-teaching days', 'holiday.'],
        'user' => ['Users', 'user.'],
    ];

    /** Key fragments that must never be stored. */
    protected const SECRET_KEYS = '/password|token|secret|bank|account|signature|passcode/i';

    public function record(string $action, string $summary, ?Model $subject = null, array $meta = []): AuditEntry
    {
        return AuditEntry::create([
            'actor_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'summary' => Str::limit($summary, 250, ''),
            'meta' => $meta === [] ? null : $this->clean($meta),
            'created_at' => now(),
        ]);
    }

    /**
     * Newest first, filtered by action group, an inclusive Blantyre date
     * range and a search over actor name and summary.
     *
     * @param  array{group?: ?string, from?: ?string, to?: ?string, q?: ?string}  $filters
     */
    public function page(array $filters): LengthAwarePaginator
    {
        $group = self::GROUPS[$filters['group'] ?? ''] ?? null;
        $from = $this->day($filters['from'] ?? null);
        $to = $this->day($filters['to'] ?? null);
        $term = Claim::searchTerm($filters['q'] ?? null);
        $like = $term === '' ? null : Claim::likePattern($term);

        return AuditEntry::query()
            ->with('actor:id,name')
            ->when($group, fn ($q) => $q->where('action', 'like', $group[1].'%'))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->copy()->startOfDay()->utc()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->copy()->endOfDay()->utc()))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w
                ->whereRaw("LOWER(audit_logs.summary) LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('actor', fn ($a) => $a->whereRaw("LOWER(users.name) LIKE ? ESCAPE '!'", [$like]))))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    protected function day(?string $value): ?Carbon
    {
        if (! filled($value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value, ClaimDay::TIMEZONE) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function clean(array $meta): array
    {
        $out = [];

        foreach ($meta as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEYS, $key)) {
                continue;
            }

            $out[$key] = is_array($value) ? $this->clean($value) : $value;
        }

        return $out;
    }
}
