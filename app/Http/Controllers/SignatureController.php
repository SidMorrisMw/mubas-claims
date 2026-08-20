<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSignatureRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;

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
}
