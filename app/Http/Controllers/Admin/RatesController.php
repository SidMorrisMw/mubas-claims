<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Qualification;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreHourlyRateRequest;
use App\Http\Requests\Admin\UpdateClaimDeadlineDayRequest;
use App\Http\Requests\Admin\UpdateRemindAfterDaysRequest;
use App\Http\Requests\Admin\UpdateScriptsPerHourRequest;
use App\Models\AppSetting;
use App\Models\HourlyRate;
use App\Services\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RatesController extends Controller
{
    public function __construct(protected AuditLog $audit) {}

    public function index(): View
    {
        $qualifications = Qualification::cases();

        $current = collect($qualifications)->mapWithKeys(
            fn (Qualification $qualification) => [$qualification->value => HourlyRate::resolveFor($qualification, now())]
        );

        $history = HourlyRate::with('creator')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (HourlyRate $rate) => $rate->qualification->value);

        return view('admin.rates.index', [
            'qualifications' => $qualifications,
            'current' => $current,
            'history' => $history,
            'scriptsPerHour' => AppSetting::scriptsPerHour(),
            'remindAfterDays' => AppSetting::remindAfterDays(),
            'claimDeadlineDay' => AppSetting::claimDeadlineDay(),
        ]);
    }

    public function updateScriptsPerHour(UpdateScriptsPerHourRequest $request): RedirectResponse
    {
        $old = AppSetting::scriptsPerHour();

        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, (string) $request->validated('scripts_per_hour'), Auth::id());

        $this->audit->record('settings.scripts_per_hour', 'Changed scripts per hour', null, [
            'old' => $old, 'new' => (int) $request->validated('scripts_per_hour'),
        ]);

        return redirect()->route('admin.rates.index')->with('success', 'Scripts per hour updated.');
    }

    public function updateRemindAfterDays(UpdateRemindAfterDaysRequest $request): RedirectResponse
    {
        $old = AppSetting::remindAfterDays();
        $new = (int) $request->validated('remind_after_days');

        AppSetting::set(AppSetting::REMIND_AFTER_DAYS, (string) $new, Auth::id());

        $this->audit->record('settings.remind_after_days', 'Changed remind after (days)', null, ['old' => $old, 'new' => $new]);

        return redirect()->route('admin.rates.index')->with('success', 'Reminder setting updated.');
    }

    public function updateClaimDeadlineDay(UpdateClaimDeadlineDayRequest $request): RedirectResponse
    {
        $old = AppSetting::claimDeadlineDay();
        $new = (int) $request->validated('claim_deadline_day');

        AppSetting::set(AppSetting::CLAIM_DEADLINE_DAY, (string) $new, Auth::id());

        $this->audit->record('settings.claim_deadline_day', 'Changed claim submission deadline day', null, ['old' => $old, 'new' => $new]);

        return redirect()->route('admin.rates.index')->with('success', 'Claim deadline day updated.');
    }

    public function store(StoreHourlyRateRequest $request): RedirectResponse
    {
        $rate = HourlyRate::create([
            'qualification' => $request->enum('qualification', Qualification::class),
            'rate_per_hour' => $request->validated('rate_per_hour'),
            'effective_from' => $request->validated('effective_from'),
            'created_by' => Auth::id(),
        ]);

        $this->audit->record('rate.created', "Added a {$rate->qualification->value} hourly rate", $rate, [
            'qualification' => $rate->qualification->value,
            'rate_per_hour' => $rate->rate_per_hour,
            'effective_from' => $request->validated('effective_from'),
        ]);

        return redirect()->route('admin.rates.index')->with('success', 'New rate added.');
    }
}
