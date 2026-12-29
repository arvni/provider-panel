<?php

namespace Tests\Feature\Referrer;

use App\Models\Referrer;
use App\Models\User;
use App\Notifications\TeamInviteNotification;
use App\Services\TeamInvites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * BION staff add users to a center by email invite; centers cannot.
 */
class TeamInviteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    private Referrer $referrer;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        foreach (['Admin.User.Index', 'Admin.User.Create', 'Admin.User.Update'] as $permission) {
            Permission::findOrCreate($permission);
        }
        $this->admin = User::factory()->create(['active' => true]);
        $this->admin->givePermissionTo(['Admin.User.Index', 'Admin.User.Create', 'Admin.User.Update']);

        $this->role = Role::findOrCreate('report viewer');
        $this->owner = User::factory()->create(['active' => true, 'referrer_id' => 42]);
        $this->referrer = Referrer::create(['id' => 42, 'name' => 'Center 42', 'active' => true, 'owner_user_id' => $this->owner->id]);
    }

    private function invite(array $overrides = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.referrers.users.store', 42), array_merge([
            'name' => 'Second User',
            'email' => 'second@example.com',
            'mobile' => '123',
            'roles' => [$this->role->id],
        ], $overrides));
    }

    private function inviteUrl(User $user): string
    {
        $url = null;
        Notification::assertSentTo($user, TeamInviteNotification::class, function ($n) use (&$url) {
            $url = $n->url;

            return true;
        });

        return $url;
    }

    public function test_staff_invite_a_user_who_then_sets_a_password(): void
    {
        $this->invite()->assertSessionHasNoErrors();

        $user = User::where('email', 'second@example.com')->sole();
        $this->assertSame(42, $user->referrer_id);
        $this->assertTrue($user->hasRole('report viewer'));
        $this->assertNotNull($user->invited_at);
        $this->assertNull($user->invite_accepted_at);

        $url = $this->inviteUrl($user);
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('Auth/AcceptInvite'));
        $this->post($url, ['password' => 'a-Long-pass-123', 'password_confirmation' => 'a-Long-pass-123'])
            ->assertRedirect(route('login'));

        $user->refresh();
        $this->assertNotNull($user->invite_accepted_at);
        $this->assertTrue(Hash::check('a-Long-pass-123', $user->password));

        // Single use.
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_a_resent_invite_retires_the_old_link(): void
    {
        $this->invite();
        $user = User::where('email', 'second@example.com')->sole();
        $oldUrl = $this->inviteUrl($user);

        $this->travel(1)->seconds();
        $this->actingAs($this->admin)->post(route('admin.referrers.users.resend', [42, $user->id]))->assertSessionHasNoErrors();

        $this->get($oldUrl)->assertRedirect(route('login'));
        $this->get(app(TeamInvites::class)->url($user->fresh()))->assertOk();
    }

    public function test_an_https_link_opens_behind_the_tls_proxy(): void
    {
        $this->invite();
        $user = User::where('email', 'second@example.com')->sole();

        // Signed as https (production), but nginx reaches the app over plain
        // http from the Docker network and says so in X-Forwarded-Proto.
        URL::forceScheme('https');
        $url = app(TeamInvites::class)->url($user);
        URL::forceScheme(null);
        $plain = preg_replace('/^https:/', 'http:', $url);

        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.2'])
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get($plain)
            ->assertOk();
    }

    public function test_an_expired_link_is_refused(): void
    {
        $this->invite();
        $url = $this->inviteUrl(User::where('email', 'second@example.com')->sole());

        $this->travel(73)->hours();

        $this->get($url)->assertForbidden();
    }

    public function test_an_email_with_an_account_is_refused(): void
    {
        $this->invite(['email' => $this->owner->email])
            ->assertSessionHasErrors(['email' => 'This email already has an account.']);
    }

    public function test_a_center_user_cannot_invite(): void
    {
        $this->actingAs($this->owner)->post(route('admin.referrers.users.store', 42), [
            'name' => 'X', 'email' => 'x@example.com', 'roles' => [$this->role->id],
        ])->assertForbidden();
        $this->actingAs($this->owner)->get(route('admin.referrers.show', 42))->assertForbidden();
    }

    public function test_the_owner_cannot_be_switched_off_until_another_is_chosen(): void
    {
        $this->invite();
        $member = User::where('email', 'second@example.com')->sole();

        $this->actingAs($this->admin)->put(route('admin.referrers.users.active', [42, $this->owner->id]), ['active' => false])
            ->assertSessionHasErrors('user');

        $this->actingAs($this->admin)->put(route('admin.referrers.owner', 42), ['user_id' => $member->id])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put(route('admin.referrers.users.active', [42, $this->owner->id]), ['active' => false])
            ->assertSessionHasNoErrors();

        $this->assertSame($member->id, $this->referrer->fresh()->owner_user_id);
        $this->assertFalse((bool) $this->owner->fresh()->active);
    }

    public function test_the_team_page_lists_the_centers_users(): void
    {
        $this->invite();

        $this->actingAs($this->admin)->get(route('admin.referrers.show', 42))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Referrer/Show')
                ->has('users', 2)
                ->where('users.0.is_owner', true)
                ->where('users.1.invite_pending', true));
        $this->actingAs($this->admin)->get(route('admin.referrers.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('referrers.data.0.users_count', 2));
    }

    public function test_a_switched_off_center_cannot_sign_in(): void
    {
        $this->owner->update(['password' => Hash::make('secret-pass-1')]);
        $this->referrer->update(['active' => false]);

        $this->post(route('login'), ['email' => $this->owner->email, 'password' => 'secret-pass-1'])
            ->assertSessionHasErrors('email');
    }

    public function test_sync_invites_the_first_user_of_a_new_center(): void
    {
        Role::findOrCreate(User::PROVIDER_ROLE);
        Cache::put('api_sanctum_token', encrypt('test-token'));
        Http::fake([config('api.server_url').config('api.referrers_path').'*' => Http::response(['data' => [[
            'id' => 99, 'name' => 'New Center', 'email' => 'new-center@example.com', 'phoneNo' => '1',
            'isActive' => true, 'billingInfo' => [], 'contactInfo' => [],
        ]]])]);

        $this->artisan('sync:referrers')->assertSuccessful();

        $user = User::where('referrer_id', 99)->sole();
        $this->assertSame($user->id, Referrer::find(99)->owner_user_id);
        $this->assertTrue($user->hasRole(User::PROVIDER_ROLE));
        Notification::assertSentTo($user, TeamInviteNotification::class);
        $this->assertFalse(Hash::check('P@ssw0rd', $user->password));
    }
}
