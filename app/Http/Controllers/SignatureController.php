<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSignatureRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SignatureController extends Controller
{
    public function update(UpdateSignatureRequest $request): RedirectResponse
    {
        $user = $request->user();
        $previousPath = $user->signature_path;

        $path = $request->file('signature')->store('signatures', 'local');

        $user->update(['signature_path' => $path]);

        if ($previousPath) {
            Storage::disk('local')->delete($previousPath);
        }

        return Redirect::route('profile.edit')->with('status', 'signature-updated');
    }

    /**
     * Streams a signature image from the private disk. Never a public
     * URL — a signature is only shown to its owner, or to someone viewing
     * a claim that owner has decided on (UserPolicy::viewSignature()).
     */
    public function show(User $user): StreamedResponse
    {
        Gate::authorize('viewSignature', $user);

        if (! $user->signature_path || ! Storage::disk('local')->exists($user->signature_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($user->signature_path);
    }
}
