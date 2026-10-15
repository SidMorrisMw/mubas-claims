<?php

namespace App\Http\Controllers;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Services\ClaimVerification;
use App\Services\ClaimDay;
use Illuminate\Http\Response;

/**
 * The public page a claim's QR code opens. Reached only through a signed
 * link; shows the reference, period, status and paid date and nothing else.
 * Every failure is the same neutral page, so nothing reveals whether a
 * reference exists.
 */
class ClaimVerificationController extends Controller
{
    public function show(string $reference): Response
    {
        $claim = Claim::query()
            ->select(['id', 'reference', 'status', 'period_label', 'period_start', 'period_end', 'paid_at'])
            ->where('reference', $reference)
            ->where('status', '!=', ClaimStatus::Draft->value)
            ->first();

        if (! $claim) {
            return self::neutral();
        }

        return self::withPrivateHeaders(response()->view('verify.claim', [
            'crest' => app(ClaimVerification::class)->crestDataUri(),
            'reference' => $claim->reference,
            'period' => $claim->period_label ?: $claim->period_start->format('d M Y').' to '.$claim->period_end->format('d M Y'),
            'status' => ClaimVerification::statusWords($claim->status),
            'badge' => ClaimVerification::badge($claim->status),
            'stages' => ClaimVerification::stages($claim->status),
            'paidDate' => $claim->status === ClaimStatus::Paid && $claim->paid_at
                ? $claim->paid_at->copy()->timezone(ClaimDay::TIMEZONE)->format('d M Y')
                : null,
            'checkedAt' => now()->timezone(ClaimDay::TIMEZONE)->format('d M Y, H:i'),
        ]));
    }

    /** The one failure page: bad signature, unknown reference and drafts alike. */
    public static function neutral(): Response
    {
        return self::withPrivateHeaders(response()->view('verify.claim', ['reference' => null, 'crest' => app(ClaimVerification::class)->crestDataUri()], 404));
    }

    protected static function withPrivateHeaders(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
