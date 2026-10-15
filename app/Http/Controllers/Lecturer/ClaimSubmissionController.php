<?php

namespace App\Http\Controllers\Lecturer;

use App\Exceptions\BankDetailsMissingException;
use App\Exceptions\ClaimNotEditableException;
use App\Exceptions\ClaimNotReadyException;
use App\Exceptions\ClaimOverlapException;
use App\Exceptions\DutyDateException;
use App\Exceptions\FutureSessionException;
use App\Exceptions\NoApplicableRateException;
use App\Exceptions\NonTeachingOverrideException;
use App\Exceptions\OdelSessionDateException;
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
        } catch (BankDetailsMissingException $e) {
            // A person should never be told something is missing without
            // being shown where to fix it.
            return redirect()->route('lecturer.claims.summary', $claim)
                ->with('submission_error', $e->getMessage())
                ->with('submission_error_action', ['url' => route('profile.edit').'#bank-details', 'label' => 'Add bank details']);
        } catch (NonTeachingOverrideException $e) {
            // Back to the builder, where the sessions that need a reason are.
            return redirect()->route('lecturer.claims.sessions', ['period' => $claim->periodKey()])
                ->with('timetable_notice', $e->getMessage());
        } catch (OdelSessionDateException $e) {
            return redirect()->route('lecturer.claims.summary', $claim)
                ->with('submission_error', $e->getMessage())
                ->with('submission_error_action', ['url' => route('lecturer.claims.sessions', ['period' => $claim->periodKey()]), 'label' => 'Edit your ODeL sessions']);
        } catch (FutureSessionException $e) {
            return redirect()->route('lecturer.claims.sessions', ['period' => $claim->periodKey()])
                ->with('timetable_notice', $e->getMessage());
        } catch (DutyDateException $e) {
            return redirect()->route('lecturer.claims.summary', $claim)
                ->with('submission_error', $e->getMessage())
                ->with('submission_error_action', ['url' => route('lecturer.claims.sessions', ['period' => $claim->periodKey()]), 'label' => 'Edit your duties']);
        } catch (ClaimNotReadyException $e) {
            return redirect()->route('lecturer.claims.summary', $claim)
                ->with('submission_error', 'This claim is not ready to submit yet. '.implode(' ', $e->missing))
                ->with('submission_error_action', ['url' => route('lecturer.claims.sessions', ['period' => $claim->periodKey()]), 'label' => 'Back to your claim']);
        } catch (NoApplicableRateException $e) {
            return redirect()->route('lecturer.claims.summary', $claim)->with('submission_error', $e->getMessage());
        } catch (ClaimOverlapException $e) {
            return redirect()->route('lecturer.claims.summary', $claim)
                ->with('submission_error', $e->getMessage())
                ->with('conflicting_claim_id', $e->conflictingClaimId);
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
