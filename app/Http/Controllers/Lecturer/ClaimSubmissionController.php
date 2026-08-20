<?php

namespace App\Http\Controllers\Lecturer;

use App\Exceptions\BankDetailsMissingException;
use App\Exceptions\ClaimNotEditableException;
use App\Exceptions\ClaimOverlapException;
use App\Exceptions\NoApplicableRateException;
use App\Http\Controllers\Controller;
use App\Models\Claim;
use App\Services\ClaimSubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ClaimSubmissionController extends Controller
{
    public function __construct(protected ClaimSubmissionService $submission) {}

    public function store(Request $request, Claim $claim): RedirectResponse
    {
        abort_unless($claim->lecturer_id === $request->user()->id, 403);

        try {
            $submitted = $this->submission->submit($claim, $request->user());
        } catch (BankDetailsMissingException|NoApplicableRateException $e) {
            return redirect()->route('lecturer.claims.summary', $claim)->with('submission_error', $e->getMessage());
        } catch (ClaimOverlapException) {
            return redirect()->route('lecturer.claims.summary', $claim)->with(
                'submission_error',
                'This period now overlaps another claim of yours that was submitted while you were reviewing this one.'
            );
        } catch (ClaimNotEditableException) {
            return redirect()->route('lecturer.dashboard')->with(
                'timetable_notice',
                'This claim is no longer a draft, so it could not be submitted again.'
            );
        }

        $this->submission->notifyHod($submitted);

        return redirect()->route('lecturer.dashboard')->with('claim_submitted', $submitted->id);
    }
}
