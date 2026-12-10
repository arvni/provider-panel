<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TeamInvites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An invited center user sets their password from the emailed link, then
 * signs in as usual (with the emailed login code).
 */
class AcceptInviteController extends Controller
{
    public function show(Request $request, User $user, TeamInvites $invites): Response|RedirectResponse
    {
        if (! $invites->matches($user, $request->query('v'))) {
            return redirect()->route('login')->withErrors(['email' => 'This invite link is no longer valid. Ask BION to send a new one.']);
        }

        return Inertia::render('Auth/AcceptInvite', [
            'email' => $user->email,
            'name' => $user->name,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, User $user, TeamInvites $invites): RedirectResponse
    {
        if (! $invites->matches($user, $request->query('v'))) {
            return redirect()->route('login')->withErrors(['email' => 'This invite link is no longer valid. Ask BION to send a new one.']);
        }

        $request->validate([
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user->forceFill([
            'password' => Hash::make($request->string('password')),
            'invite_accepted_at' => now(),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        return redirect()->route('login')->with('status', 'Your password is set. You can sign in now.');
    }
}
