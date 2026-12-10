<?php

namespace App\Console\Commands;

use App\Exceptions\ApiServiceException;
use App\Models\Referrer;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiService;
use App\Services\TeamInvites;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncReferrers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:referrers';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync Referrers List with the lis server';

    /**
     * Execute the console command.
     *
     * @throws ApiServiceException
     */
    private TeamInvites $invites;

    public function handle(TeamInvites $invites)
    {
        $this->invites = $invites;
        $this->info('fetch referrers from server :'.config('api.referrers_path'));
        $url = config('api.server_url').config('api.referrers_path');
        $data = ApiService::get($url);

        if ($data->ok()) {
            $referrers = $data->json();
            foreach ($referrers['data'] as $referrer) {
                $this->syncReferrer($referrer);
            }
        }
    }

    /**
     * Keep the center's record in step with the LIS and make sure it has a
     * user. Further team members are never touched here.
     */
    private function syncReferrer(array $data): void
    {
        $record = Referrer::find($data['id']) ?? new Referrer(['id' => $data['id']]);
        $wasActive = $record->exists ? $record->active : null;
        $meta = $record->meta ?? [];
        if (isset($data['billingInfo'])) {
            $meta['billing'] = $data['billingInfo'];
        }
        if (isset($data['contactInfo'])) {
            $meta['contact'] = $data['contactInfo'];
        }
        $record->fill([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phoneNo'] ?? null,
            'meta' => $meta,
            'active' => (bool) $data['isActive'],
        ])->save();

        $users = User::where('referrer_id', $record->id)->orderBy('id')->get();

        if ($users->isEmpty()) {
            $this->createOwner($record, $data);

            return;
        }

        if (! $record->owner_user_id) {
            $record->update(['owner_user_id' => $users->first()->id]);
        }

        foreach ($users as $user) {
            // Billing and contact are the center's; every team member shows them.
            $user->meta = [...($user->meta ?? []), ...array_intersect_key($meta, array_flip(['billing', 'contact']))];
            // The LIS turning a center off (or back on) applies to the whole team.
            // Otherwise a user's own active switch is left as an admin set it.
            if ($wasActive === null || $wasActive !== $record->active) {
                $user->active = $record->active;
            }
            if ($user->isDirty()) {
                $user->save();
            }
        }
    }

    /**
     * A new center's first user: its LIS email, invited to set a password,
     * with the default provider role.
     */
    private function createOwner(Referrer $record, array $data): void
    {
        $email = $data['email'] ?? null;
        if (! $email || User::where('email', $email)->exists()) {
            Log::warning('sync:referrers could not create a user for a new center', [
                'referrer_id' => $record->id,
                'reason' => $email ? 'email already has an account' : 'no email',
            ]);

            return;
        }

        $role = Role::findOrCreate(User::PROVIDER_ROLE);
        $this->invites->invite($record, [
            'name' => $data['name'],
            'email' => $email,
            'mobile' => $data['phoneNo'] ?? null,
        ], [$role->id]);
    }
}
