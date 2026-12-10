<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Referrer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * The admin order list's Provider filter used to pass the typed text as the
 * column name, so any letter produced an SQL error.
 */
class AdminOrderProviderFilterTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Permission::findOrCreate('Admin.Order.Index');
        $admin = User::factory()->create(['active' => true]);
        $admin->givePermissionTo('Admin.Order.Index');

        return $admin;
    }

    private function filter(string $text)
    {
        return $this->actingAs($this->admin())
            ->get(route('admin.orders.index', ['filters' => ['user_name' => $text]]));
    }

    private Order $saraOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $sara = User::factory()->create(['name' => 'Sara Clinic User', 'referrer_id' => 42]);
        Referrer::create(['id' => 42, 'name' => 'Royal Hospital', 'active' => true]);
        $other = User::factory()->create(['name' => 'Other Person', 'referrer_id' => 7]);
        Referrer::create(['id' => 7, 'name' => 'Muscat Lab', 'active' => true]);
        $this->saraOrder = Order::factory()->create(['user_id' => $sara->id]);
        Order::factory()->create(['user_id' => $other->id]);
    }

    public function test_a_single_letter_does_not_break_the_list(): void
    {
        $this->filter('s')->assertOk()->assertInertia(fn ($page) => $page->has('orders.data', 2));
    }

    public function test_it_matches_the_users_name(): void
    {
        $this->filter('Sara')->assertOk()
            ->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.id', $this->saraOrder->id));
    }

    public function test_it_matches_the_centers_name(): void
    {
        $this->filter('Royal')->assertOk()
            ->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.id', $this->saraOrder->id));
    }
}
