<?php

namespace App\Http\Controllers;

use App\Services\ReportBuilder;
use App\Services\ReportFilters;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Reports page and its PDF. The role middleware on the route is the
 * gate; what the report covers comes from the signed-in user alone.
 */
class ReportController extends Controller
{
    public function __construct(protected ReportBuilder $reports) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $filters = ReportFilters::fromRequest($request, $this->reports->hasDepartmentFilter($user));

        return view('reports.show', [
            'report' => $this->reports->build($user, $filters),
            'filters' => $filters,
            'options' => $this->reports->options($user),
        ]);
    }

    public function pdf(Request $request): Response
    {
        $user = $request->user();
        $filters = ReportFilters::fromRequest($request, $this->reports->hasDepartmentFilter($user));
        $report = $this->reports->build($user, $filters);

        // Subsetting embeds only the glyphs used. Without it each DejaVu font is
        // embedded whole and a text-only report weighs close to 900 KB.
        return Pdf::loadView('reports.pdf', ['report' => $report])
            ->setOption('enable_font_subsetting', true)
            ->download('MUBAS-'.$user->role->value.'-report-'.$report->generatedAt->format('Y-m-d').'.pdf');
    }
}
