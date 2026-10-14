<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Qualification;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreHourlyRateRequest;
use App\Http\Requests\Admin\UpdateScriptsPerHourRequest;
use App\Models\AppSetting;
use App\Models\HourlyRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RatesController extends Controller
{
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
        ]);
    }

    public function updateScriptsPerHour(UpdateScriptsPerHourRequest $request): RedirectResponse
    {
        AppSetting::set(AppSetting::SCRIPTS_PER_HOUR, (string) $request->validated('scripts_per_hour'), Auth::id());

        return redirect()->route('admin.rates.index')->with('success', 'Scripts per hour updated.');
    }

    public function store(StoreHourlyRateRequest $request): RedirectResponse
    {
        HourlyRate::create([
            'qualification' => $request->enum('qualification', Qualification::class),
            'rate_per_hour' => $request->validated('rate_per_hour'),
            'effective_from' => $request->validated('effective_from'),
            'created_by' => Auth::id(),
        ]);

        return redirect()->route('admin.rates.index')->with('success', 'New rate added.');
    }
}
