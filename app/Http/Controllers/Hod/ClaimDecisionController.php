<?php

namespace App\Http\Controllers\Hod;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hod\ApproveClaimRequest;
use App\Http\Requests\Hod\RejectClaimRequest;
use App\Models\Claim;
use App\Services\ClaimDecisionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ClaimDecisionController extends Controller
{
    public function __construct(protected ClaimDecisionService $decisions) {}

    public function approve(ApproveClaimRequest $request, Claim $claim): RedirectResponse
    {
        Gate::authorize('review', $claim);

        $decided = $this->decisions->approve($claim, $request->user(), $request->validated('comment'));
        $this->decisions->notifyDean($decided);

        return redirect()->route('hod.approvals')->with('claim_approved', $decided->id);
    }

    public function reject(RejectClaimRequest $request, Claim $claim): RedirectResponse
    {
        Gate::authorize('review', $claim);

        $decided = $this->decisions->reject($claim, $request->user(), $request->validated('comment'));
        $this->decisions->notifyLecturer($decided);

        return redirect()->route('hod.approvals')->with('claim_rejected', $decided->id);
    }
}
