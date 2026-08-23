<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInviteRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Where a signed onboarding invite lands. The GET route's own `signed`
 * middleware already rejects a link past its 7-day expiry or a tampered
 * URL; what's checked here on top of that is the token still matching
 * (a resend moves it on, even before the old link's own expiry) and the
 * invite not already having been accepted.
 */
class InviteAcceptanceController extends Controller
{
    public function show(Request $request, User $lecturer): View
    {
        $token = $request->query('token');

        if (! $lecturer->hasUsableInvite($token)) {
            return view('auth.invite-unavailable');
        }

        return view('auth.invite-accept', ['lecturer' => $lecturer, 'token' => $token]);
    }

    public function store(AcceptInviteRequest $request, User $lecturer): View|RedirectResponse
    {
        if (! $lecturer->hasUsableInvite($request->validated('token'))) {
            return view('auth.invite-unavailable');
        }

        $lecturer->forceFill([
            'password' => Hash::make($request->validated('password')),
            'bank_name' => $request->validated('bank_name'),
            'bank_branch' => $request->validated('bank_branch'),
            'account_number' => $request->validated('account_number'),
            'account_holder_name' => $request->validated('account_holder_name'),
            'invite_accepted_at' => now(),
        ])->save();

        Auth::login($lecturer);
        $request->session()->regenerate();

        return redirect()->route('lecturer.dashboard');
    }
}
