<?php

namespace Tests\Feature\Order;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * The report download fetches a zip from the lab. When the lab has nothing to
 * hand over (an order whose tests are all reportless) or can't be reached, the
 * provider lands back on the order with a message instead of a 500.
 */
class DownloadReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Cache::put('api_sanctum_token', encrypt('test-token'));
    }

    private function reportedOrder(User $owner): Order
    {
        return Order::create([
            'user_id' => $owner->id,
            'status' => OrderStatus::REPORTED,
            'server_id' => '2896',
        ]);
    }

    private function fakeLab(mixed $body, int $status): void
    {
        Http::fake([
            config('api.server_url').config('api.report_path').'2896/report' => Http::response($body, $status),
        ]);
    }

    public function test_it_downloads_the_zip_and_marks_the_order_downloaded(): void
    {
        $owner = User::factory()->create();
        $order = $this->reportedOrder($owner);
        $this->fakeLab('zip-bytes', 200);

        $this->actingAs($owner)
            ->get(route('orders.report', $order))
            ->assertOk()
            ->assertDownload("$order->orderId.zip");

        $this->assertSame(OrderStatus::REPORT_DOWNLOADED, $order->fresh()->status);

        // The controller writes to the real disk (it builds the path for the
        // download itself), so clear the file it left behind.
        Storage::disk('local')->delete("Users/$owner->id/Orders/$order->orderId.zip");
    }

    public function test_an_order_the_lab_has_no_file_for_goes_back_to_the_order_with_a_message(): void
    {
        $owner = User::factory()->create();
        $order = $this->reportedOrder($owner);
        $this->fakeLab(['message' => 'No files found to download'], 404);

        $this->actingAs($owner)
            ->get(route('orders.report', $order))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('error', true)
            ->assertSessionHas('status', 'The lab has no report file for this order. Please contact the lab if you expected one.');

        $this->assertSame(OrderStatus::REPORTED, $order->fresh()->status);
    }

    public function test_a_lab_failure_goes_back_to_the_order_with_a_retry_message(): void
    {
        $owner = User::factory()->create();
        $order = $this->reportedOrder($owner);
        $this->fakeLab('boom', 500);

        $this->actingAs($owner)
            ->get(route('orders.report', $order))
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('error', true)
            ->assertSessionHas('status', 'The report could not be fetched from the lab. Please try again shortly.');
    }
}
