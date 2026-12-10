<?php

namespace Tests\Feature\Referrer;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Patient;
use App\Models\Referrer;
use App\Models\Test;
use App\Models\User;
use App\Notifications\OrderStatusUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Several users of one center share its orders, patients and pre-orders; users
 * of another center see none of them.
 */
class CenterTeamTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-webhook-secret';

    private User $owner;

    private User $member;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        config(['webhook.secret' => self::SECRET]);

        $this->owner = $this->provider(['referrer_id' => 42]);
        $this->member = $this->provider(['referrer_id' => 42]);
        $this->stranger = $this->provider(['referrer_id' => 7]);
        Referrer::create(['id' => 42, 'name' => 'Center 42', 'active' => true, 'owner_user_id' => $this->owner->id]);
        Referrer::create(['id' => 7, 'name' => 'Center 7', 'active' => true, 'owner_user_id' => $this->stranger->id]);
    }

    private function provider(array $attributes): User
    {
        // The factory picks `active` at random; team members here are active unless a test says not.
        $user = User::factory()->create(['active' => true, ...$attributes]);
        $role = Role::findOrCreate(User::PROVIDER_ROLE);
        foreach (User::PROVIDER_PERMISSIONS as $permission) {
            Permission::findOrCreate($permission);
        }
        $role->syncPermissions(User::PROVIDER_PERMISSIONS);
        $user->assignRole($role);

        return $user;
    }

    private function postSigned(string $routeName, array $payload)
    {
        $body = json_encode($payload);

        return $this->call('POST', route($routeName), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $body, self::SECRET),
        ], $body);
    }

    private function orderPayload(array $order = []): array
    {
        return [
            'order' => array_merge([
                'id' => 1001,
                'status' => 'processing',
                'main_patient' => ['id' => 5001, 'fullName' => 'Alice', 'nationality' => 'IR', 'dateOfBirth' => '1990-01-01', 'gender' => 1],
                'orderItems' => [[
                    'id' => 'oi-1',
                    'test_id' => 1,
                    'test' => ['id' => 1, 'name' => 'Karyotype', 'code' => 'KAR'],
                    'samples' => [['sample_type_id' => 1, 'sampleType' => ['id' => 1, 'name' => 'Blood'], 'patientId' => 5001]],
                    'patients' => [['id' => '5001', 'fullName' => 'Alice', 'nationality' => 'IR', 'dateOfBirth' => '1990-01-01', 'gender' => 1, 'is_main' => true]],
                ]],
            ], $order),
            'referrer_id' => 42,
        ];
    }

    public function test_a_record_takes_its_creators_center(): void
    {
        $order = Order::factory()->create(['user_id' => $this->member->id]);
        $staffOrder = Order::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->assertSame(42, $order->referrer_id);
        $this->assertNull($staffOrder->referrer_id);
    }

    public function test_team_members_share_orders_and_patients(): void
    {
        $patient = Patient::factory()->create(['user_id' => $this->member->id, 'fullName' => 'Shared Patient']);
        $order = Order::factory()->create(['user_id' => $this->member->id, 'main_patient_id' => $patient->id]);

        $this->assertTrue($this->owner->can('view', $order));
        $this->assertTrue($this->owner->can('view', $patient));
        $this->assertFalse($this->stranger->can('view', $order));
        $this->assertFalse($this->stranger->can('view', $patient));

        $this->actingAs($this->owner)->get(route('orders.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('orders.data.0.id', $order->id));
        $this->actingAs($this->stranger)->get(route('orders.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('orders.data', 0));
        $this->actingAs($this->owner)->get(route('patients.index'))->assertOk()
            ->assertSee('Shared Patient');
    }

    public function test_a_draft_is_editable_by_the_whole_team_only(): void
    {
        $draft = Order::factory()->create(['user_id' => $this->member->id, 'status' => OrderStatus::PENDING]);

        $this->assertTrue($this->owner->can('update', $draft));
        $this->assertFalse($this->stranger->can('update', $draft));
    }

    public function test_lis_records_are_filed_under_the_owner(): void
    {
        $this->postSigned('api.webhooks.orders.import', $this->orderPayload())->assertOk();

        $order = Order::where('server_id', 1001)->sole();
        $this->assertSame($this->owner->id, $order->user_id);
        $this->assertSame(42, $order->referrer_id);
    }

    public function test_the_lis_echo_of_a_members_order_does_not_duplicate_it(): void
    {
        $order = Order::factory()->create(['user_id' => $this->member->id, 'status' => OrderStatus::REQUESTED]);

        $this->postSigned('api.webhooks.orders.import', $this->orderPayload(['referrer_order_id' => $order->id]))->assertOk();

        $this->assertSame(1, Order::count());
        $this->assertSame(1001, (int) $order->fresh()->server_id);
        // The order stays with the member who created it.
        $this->assertSame($this->member->id, $order->fresh()->user_id);
    }

    public function test_a_members_patient_is_matched_not_duplicated_and_keeps_its_creator(): void
    {
        $patient = Patient::factory()->create(['user_id' => $this->member->id, 'server_id' => 5001]);

        $this->postSigned('api.webhooks.orders.import', $this->orderPayload())->assertOk();

        $this->assertSame(1, Patient::where('server_id', 5001)->count());
        $this->assertSame($this->member->id, $patient->fresh()->user_id);
        $this->assertSame($patient->id, Order::sole()->main_patient_id);
    }

    public function test_every_active_team_member_hears_about_an_order(): void
    {
        Notification::fake();
        $inactive = $this->provider(['referrer_id' => 42, 'active' => false]);
        $order = Order::factory()->create(['user_id' => $this->member->id, 'status' => OrderStatus::PROCESSING]);

        $order->update(['status' => OrderStatus::REPORTED]);

        Notification::assertSentTo([$this->owner, $this->member], OrderStatusUpdated::class);
        Notification::assertNotSentTo([$inactive, $this->stranger], OrderStatusUpdated::class);
    }

    public function test_the_center_test_list_is_shared(): void
    {
        $test = Test::factory()->create();
        $this->owner->Tests()->sync([$test->id]);

        $this->assertDatabaseHas('referrer_test', ['referrer_id' => 42, 'test_id' => $test->id]);
        $this->assertSame([$test->id], $this->member->Tests()->pluck('tests.id')->all());
        $this->assertSame([], $this->stranger->Tests()->pluck('tests.id')->all());
    }

    public function test_sync_keeps_the_team_and_sets_the_owner(): void
    {
        Cache::put('api_sanctum_token', encrypt('test-token'));
        Http::fake([config('api.server_url').config('api.referrers_path').'*' => Http::response(['data' => [[
            'id' => 42, 'name' => 'Center 42 renamed', 'email' => 'c42@example.com', 'phoneNo' => '1',
            'isActive' => false, 'billingInfo' => ['vat' => 'X'], 'contactInfo' => [],
        ]]])]);

        $this->artisan('sync:referrers')->assertSuccessful();

        $this->assertSame(2, User::where('referrer_id', 42)->count());
        $referrer = Referrer::find(42);
        $this->assertSame('Center 42 renamed', $referrer->name);
        $this->assertFalse($referrer->active);
        // The LIS turning the center off locks out the whole team.
        $this->assertFalse((bool) $this->owner->fresh()->active);
        $this->assertFalse((bool) $this->member->fresh()->active);
        $this->assertSame(['vat' => 'X'], $this->member->fresh()->meta['billing']);
    }
}
