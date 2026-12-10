<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Referrer;
use App\Models\User;
use App\Services\TeamInvites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Invite, re-invite and switch on/off the users of one center.
 */
class ReferrerUserController extends Controller
{
    public const MAX_USERS = 20;

    public function store(Request $request, Referrer $referrer, TeamInvites $invites): RedirectResponse
    {
        $this->authorize('create', User::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'mobile' => ['nullable', 'string', 'max:32'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', Rule::exists('roles', 'id')->where(fn ($q) => $q->where('name', 'not like', 'admin%'))],
        ], [
            'email.unique' => 'This email already has an account.',
        ]);

        if ($referrer->users()->count() >= self::MAX_USERS) {
            return back()->withErrors(['email' => 'This center already has '.self::MAX_USERS.' users.']);
        }

        $user = $invites->invite($referrer, $data, $data['roles'], $request->user());

        return back()->with(['status' => "Invite sent to {$user->email}", 'success' => true]);
    }

    public function resend(Referrer $referrer, User $user, TeamInvites $invites): RedirectResponse
    {
        $this->authorize('update', $user);
        abort_unless($user->referrer_id === $referrer->id, 404);

        if (! $invites->isPending($user)) {
            return back()->withErrors(['user' => "{$user->name} has already set a password."]);
        }

        $invites->resend($user);

        return back()->with(['status' => "Invite sent again to {$user->email}", 'success' => true]);
    }

    public function updateActive(Request $request, Referrer $referrer, User $user): RedirectResponse
    {
        $this->authorize('update', $user);
        abort_unless($user->referrer_id === $referrer->id, 404);
        $active = $request->validate(['active' => ['required', 'boolean']])['active'];

        if (! $active && $user->id === $referrer->owner_user_id) {
            return back()->withErrors(['user' => 'Choose another owner before turning off the owner.']);
        }

        // Never deleted: their orders keep them as the creator.
        $user->forceFill(['active' => $active])->save();

        return back()->with(['status' => $user->name.($active ? ' can sign in again' : ' can no longer sign in'), 'success' => true]);
    }
}
