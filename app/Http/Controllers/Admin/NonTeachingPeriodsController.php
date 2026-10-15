<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreNonTeachingPeriodRequest;
use App\Models\NonTeachingPeriod;
use App\Services\AuditLog;
use App\Services\NonTeachingPeriods;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NonTeachingPeriodsController extends Controller
{
    public function __construct(protected NonTeachingPeriods $periods, protected AuditLog $audit) {}

    public function index(): View
    {
        return view('admin.non-teaching-periods.index', ['periods' => $this->periods->all()]);
    }

    public function store(StoreNonTeachingPeriodRequest $request): RedirectResponse
    {
        $period = $this->periods->add(
            $request->validated('name'),
            $request->validated('start_date'),
            $request->validated('end_date'),
        );

        $this->audit->record('holiday.added', "Added non-teaching days: {$period->name}", $period, [
            'start_date' => $period->start_date->toDateString(),
            'end_date' => $period->end_date->toDateString(),
        ]);

        return redirect()->route('admin.periods.index')->with('success', "Added {$period->name}.");
    }

    public function destroy(NonTeachingPeriod $period): RedirectResponse
    {
        $this->periods->remove($period);

        $this->audit->record('holiday.removed', "Removed non-teaching days: {$period->name}", $period, [
            'start_date' => $period->start_date->toDateString(),
            'end_date' => $period->end_date->toDateString(),
        ]);

        return redirect()->route('admin.periods.index')->with('success', 'Removed.');
    }
}
