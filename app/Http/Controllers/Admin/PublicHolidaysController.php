<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePublicHolidayRequest;
use App\Services\PublicHolidayCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class PublicHolidaysController extends Controller
{
    public function __construct(protected PublicHolidayCalendar $holidays) {}

    public function index(): View
    {
        $holidays = collect($this->holidays->all())->sortBy('date')->values();

        return view('admin.public-holidays.index', ['holidays' => $holidays]);
    }

    public function store(StorePublicHolidayRequest $request): RedirectResponse
    {
        $holiday = $this->holidays->add($request->validated('name'), $request->validated('date'));

        return redirect()->route('admin.holidays.index')
            ->with('success', "Added {$holiday['name']} on ".Carbon::parse($holiday['date'])->format('d M Y').'.');
    }

    public function destroy(int $holiday): RedirectResponse
    {
        $this->holidays->remove($holiday);

        return redirect()->route('admin.holidays.index')->with('success', 'Holiday removed.');
    }
}
