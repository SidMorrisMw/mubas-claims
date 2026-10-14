<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreNonTeachingPeriodRequest;
use App\Models\NonTeachingPeriod;
use App\Services\NonTeachingPeriods;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class NonTeachingPeriodsController extends Controller
{
    public function __construct(protected NonTeachingPeriods $periods) {}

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

        return redirect()->route('admin.periods.index')->with('success', "Added {$period->name}.");
    }

    public function destroy(NonTeachingPeriod $period): RedirectResponse
    {
        $this->periods->remove($period);

        return redirect()->route('admin.periods.index')->with('success', 'Removed.');
    }
}
