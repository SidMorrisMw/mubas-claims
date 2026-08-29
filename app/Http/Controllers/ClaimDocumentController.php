<?php

namespace App\Http\Controllers;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Services\ClaimDocumentBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class ClaimDocumentController extends Controller
{
    public function __construct(protected ClaimDocumentBuilder $documentBuilder) {}

    public function download(Request $request, Claim $claim): Response
    {
        Gate::authorize('download', $claim);

        // A draft has never been submitted — no reference, no snapshot,
        // nothing this document can render yet.
        abort_if($claim->status === ClaimStatus::Draft, 404);

        $data = $this->documentBuilder->build($claim);

        return Pdf::loadView('documents.claim-form', ['data' => $data])
            ->download($claim->reference.'.pdf');
    }
}
