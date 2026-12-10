<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Referrer;
use App\Models\Role;
use App\Models\User;
use App\Services\TeamInvites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * BION staff manage each center's team here. Centers cannot add users.
 */
class ReferrerController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);
        $search = (string) $request->string('search');

        $referrers = Referrer::query()
            ->withCount(['users', 'users as active_users_count' => fn ($q) => $q->where('active', true)])
            ->with('owner:id,name,email')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%$search%")
                ->orWhere('email', 'like', "%$search%")
                ->orWhere('id', $search)))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Referrer/Index', ['referrers' => $referrers, 'search' => $search]);
    }

    public function show(Referrer $referrer, TeamInvites $invites): Response
    {
        $this->authorize('viewAny', User::class);

        $users = $referrer->users()
            ->with('roles:id,name')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'mobile', 'active', 'invited_at', 'invite_accepted_at', 'referrer_id'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'mobile' => $user->mobile,
                'active' => (bool) $user->active,
                'roles' => $user->roles->pluck('name'),
                'is_owner' => $user->id === $referrer->owner_user_id,
                'invite_pending' => $invites->isPending($user),
                'invited_at' => $user->invited_at,
            ]);

        return Inertia::render('Referrer/Show', [
            'referrer' => $referrer->only(['id', 'name', 'email', 'phone', 'active', 'owner_user_id']),
            'users' => $users,
            'roles' => Role::query()->where('name', 'not like', 'admin%')->orderBy('name')->get(['id', 'name']),
            'can' => [
                'invite' => request()->user()->can('create', User::class),
                'update' => request()->user()->can('update', $referrer->owner ?? new User),
            ],
        ]);
    }

    public function setOwner(Request $request, Referrer $referrer): RedirectResponse
    {
        $this->authorize('update', $referrer->owner ?? new User);
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('referrer_id', $referrer->id)->where('active', true)],
        ]);

        $referrer->update(['owner_user_id' => $data['user_id']]);

        return back()->with(['status' => 'Owner changed', 'success' => true]);
    }
}
