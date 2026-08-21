<?php

namespace App\Http\Controllers\Lecturer;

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

        // Once it's past draft-or-rejected there is nothing left to check
        // and confirm — the detail page is the right place for it from
        // here on. A rejected claim belongs here too: reviewing it before
        // resubmission is exactly what this screen is for.
        if (! $claim->isEditable()) {
            return redirect()->route('lecturer.claims.show', $claim);
        }

        $conflictingClaimId = session('conflicting_claim_id');
        $conflictingClaim = $conflictingClaimId
            ? Claim::where('id', $conflictingClaimId)->where('lecturer_id', $request->user()->id)->first()
            : null;

        return view('lecturer.claims.summary', [
            'data' => $this->summaryBuilder->build($claim),
            'submissionError' => session('submission_error'),
            'conflictingClaim' => $conflictingClaim,
        ]);
    }
}
