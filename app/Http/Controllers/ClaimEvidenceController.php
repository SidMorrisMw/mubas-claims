<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Models\ClaimSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Streams a duty's uploaded evidence from the private disk. The file is
 * only ever reached through this route: who may see it is decided by
 * ClaimPolicy::viewEvidence(), and no storage path is exposed.
 */
class ClaimEvidenceController extends Controller
{
    protected const DIRECTORY = 'claim-evidence/';

    public function show(Claim $claim, ClaimSession $session): Response|View
    {
        Gate::authorize('viewEvidence', $claim);

        // A session id from another claim is not found, never "someone else's file".
        abort_unless($session->claim_id === $claim->id, 404);

        $path = (string) $session->evidence_path;
        $disk = Storage::disk('local');

        if (! str_starts_with($path, self::DIRECTORY) || ! $disk->exists($path)) {
            return response()->view('errors.evidence-missing', ['claim' => $claim], 404);
        }

        return $disk->response(
            $path,
            $session->evidence_filename ?: basename($path),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }
}
