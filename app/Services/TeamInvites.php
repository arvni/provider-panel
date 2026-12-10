<?php

namespace App\Services;

use App\Models\Referrer;
use App\Models\User;
use App\Notifications\TeamInviteNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Adds users to a center by email invite. Only BION staff do this; centers
 * cannot add their own users.
 */
class TeamInvites
{
    public const VALID_HOURS = 72;

    /**
     * Create the user (with an unguessable password nobody knows) and email
     * them a link to set their own.
     *
     * @param  array{name: string, email: string, mobile?: string|null}  $data
     * @param  array<int, int>  $roleIds
     */
    public function invite(Referrer $referrer, array $data, array $roleIds, ?User $by = null): User
    {
        $user = DB::transaction(function () use ($referrer, $data, $roleIds, $by) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'mobile' => $data['mobile'] ?? null,
                'userName' => $this->userNameFor($data['email']),
                'password' => Hash::make(Str::random(40)),
                'referrer_id' => $referrer->id,
                'active' => true,
                'meta' => array_intersect_key($referrer->meta ?? [], array_flip(['billing', 'contact'])),
            ]);
            $user->forceFill(['invited_at' => now(), 'invited_by' => $by?->id])->save();
            $user->syncRoles($roleIds);

            if (! $referrer->owner_user_id) {
                $referrer->update(['owner_user_id' => $user->id]);
            }

            return $user;
        });

        $this->send($user);

        return $user;
    }

    /**
     * Send the invite again with a fresh link; the previous link stops working.
     */
    public function resend(User $user): void
    {
        $user->forceFill(['invited_at' => now()])->save();
        $this->send($user);
    }

    public function isPending(User $user): bool
    {
        return $user->invited_at !== null && $user->invite_accepted_at === null;
    }

    /**
     * The signed link, valid for VALID_HOURS and tied to the current invite.
     */
    public function url(User $user): string
    {
        return URL::temporarySignedRoute(
            'invites.show',
            now()->addHours(self::VALID_HOURS),
            ['user' => $user->id, 'v' => $this->version($user)],
        );
    }

    /**
     * Whether a link's version still matches the user's current invite.
     */
    public function matches(User $user, ?string $version): bool
    {
        return $this->isPending($user) && hash_equals($this->version($user), (string) $version);
    }

    private function version(User $user): string
    {
        return substr(hash_hmac('sha256', $user->id.'|'.$user->invited_at?->getTimestamp(), (string) config('app.key')), 0, 16);
    }

    private function send(User $user): void
    {
        $user->notify(new TeamInviteNotification($this->url($user), self::VALID_HOURS));
    }

    private function userNameFor(string $email): string
    {
        $base = Str::of(Str::before($email, '@'))->lower()->replaceMatches('/[^a-z0-9._-]/', '')->limit(40, '')->toString() ?: 'user';
        $name = $base;
        while (User::where('userName', $name)->exists()) {
            $name = $base.'-'.Str::lower(Str::random(4));
        }

        return $name;
    }
}
