<?php

namespace App\Http\Controllers\Lecturer;

use App\Enums\ClaimStatus;
use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Services\ClaimSummaryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClaimSummaryController extends Controller
{
    public function __construct(protected ClaimSummaryBuilder $summaryBuilder) {}

    public function show(Request $request, Claim $claim): View|RedirectResponse
    {
        abort_unless($claim->lecturer_id === $request->user()->id, 403);

        // Once submitted there is nothing left to check and confirm — the
        // detail page is the right place for it from here on.
        if ($claim->status !== ClaimStatus::Draft) {
            return redirect()->route('lecturer.claims.show', $claim);
        }

        return view('lecturer.claims.summary', [
            'data' => $this->summaryBuilder->build($claim),
            'submissionError' => session('submission_error'),
        ]);
    }
}
