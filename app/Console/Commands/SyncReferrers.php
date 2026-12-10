<?php

namespace App\Console\Commands;

use App\Exceptions\ApiServiceException;
use App\Models\Referrer;
use App\Models\User;
use App\Services\ApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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
    public function handle()
    {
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
            $owner = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'email_verified_at' => now(),
                'password' => Hash::make('P@ssw0rd'),
                'remember_token' => Str::random(10),
                'userName' => fake()->userName(),
                'meta' => [
                    'billing' => $data['billingInfo'] ?? [],
                    'contact' => $data['contactInfo'] ?? [],
                ],
                'referrer_id' => $record->id,
                'mobile' => $data['phoneNo'],
                'active' => $data['isActive'],
            ]);

            // Newly synced providers get the default provider role so they
            // have provider-facing access (role-less users have none).
            $owner->assignRole(User::PROVIDER_ROLE);
            $record->update(['owner_user_id' => $owner->id]);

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
}
