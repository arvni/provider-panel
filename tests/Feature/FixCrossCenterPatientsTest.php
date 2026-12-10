<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Patient;
use App\Models\Sample;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FixCrossCenterPatientsTest extends TestCase
{
    use RefreshDatabase;

    private User $center;

    private User $otherCenter;

    private Patient $wrong;

    private Order $order;

    private OrderItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->otherCenter = User::factory()->create(['referrer_id' => 7]);
        $this->center = User::factory()->create(['referrer_id' => 42]);
        $this->wrong = Patient::factory()->create(['user_id' => $this->otherCenter->id, 'server_id' => 5001, 'id_no' => 'X1']);

        $this->order = Order::factory()->create(['user_id' => $this->center->id]);
        $this->item = OrderItem::factory()->create(['order_id' => $this->order->id]);
    }

    private function sampleOnTheOrder(): Sample
    {
        $sample = Sample::factory()->create(['patient_id' => $this->wrong->id]);
        $sample->OrderItems()->attach($this->item->id);

        return $sample;
    }

    public function test_dry_run_reports_but_changes_nothing(): void
    {
        $sample = $this->sampleOnTheOrder();

        $this->artisan('patients:fix-cross-center')
            ->expectsOutputToContain('1 link(s) to fix')
            ->assertSuccessful();

        $this->assertSame($this->wrong->id, $sample->fresh()->patient_id);
        $this->assertSame(1, Patient::count());
    }

    public function test_apply_relinks_a_sample_to_the_centers_own_row_for_the_same_lab_patient(): void
    {
        $own = Patient::factory()->create(['user_id' => $this->center->id, 'server_id' => 5001]);
        $sample = $this->sampleOnTheOrder();

        $this->artisan('patients:fix-cross-center --apply')->assertSuccessful();

        $this->assertSame($own->id, $sample->fresh()->patient_id);
        $this->assertSame(2, Patient::count());
    }

    public function test_apply_copies_the_patient_into_the_center_when_it_has_no_row(): void
    {
        $sample = $this->sampleOnTheOrder();
        DB::table('order_item_patient')->insert([
            'order_item_id' => $this->item->id, 'patient_id' => $this->wrong->id, 'is_main' => true,
        ]);
        $this->order->update(['main_patient_id' => $this->wrong->id]);

        $this->artisan('patients:fix-cross-center --apply')->assertSuccessful();

        $copy = Patient::where('user_id', $this->center->id)->sole();
        $this->assertSame(5001, (int) $copy->server_id);
        $this->assertSame($this->wrong->fullName, $copy->fullName);
        $this->assertSame($copy->id, $sample->fresh()->patient_id);
        $this->assertSame($copy->id, $this->order->fresh()->main_patient_id);
        $this->assertDatabaseHas('order_item_patient', ['order_item_id' => $this->item->id, 'patient_id' => $copy->id]);
        // The other center's patient is untouched.
        $this->assertSame($this->otherCenter->id, $this->wrong->fresh()->user_id);
    }

    public function test_samples_already_on_the_right_center_are_left_alone(): void
    {
        $own = Patient::factory()->create(['user_id' => $this->center->id]);
        $sample = Sample::factory()->create(['patient_id' => $own->id]);
        $sample->OrderItems()->attach($this->item->id);

        $this->artisan('patients:fix-cross-center --apply')
            ->expectsOutputToContain('0 link(s) fixed')
            ->assertSuccessful();

        $this->assertSame($own->id, $sample->fresh()->patient_id);
    }
}
