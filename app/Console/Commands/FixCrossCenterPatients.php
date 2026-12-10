<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Patient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Relink samples and order patients that point at another center's patient.
 *
 * The order webhooks used to find a sample's patient by the lab's patient id
 * across every center. A lab patient seen by several centers has one row per
 * center, so the lookup could pick the wrong center's row. This finds every
 * such link and moves it to the right center's row for the same lab patient,
 * copying the patient into that center when it has no row yet.
 *
 * Dry run by default; pass --apply to write.
 */
class FixCrossCenterPatients extends Command
{
    protected $signature = 'patients:fix-cross-center {--apply : Write the changes (default is a dry run)}';

    protected $description = 'Relink samples and order items that point at another center\'s patient';

    /** @var array<string, int> */
    private array $copies = [];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $rows = [];

        DB::transaction(function () use ($apply, &$rows) {
            foreach ($this->crossCenterSamples() as $link) {
                $target = $this->patientFor($link->owner_id, $link->patient_id, $apply);
                $rows[] = ['sample', $link->id, $link->patient_id, $link->owner_id, $target ?? '(new)'];
                if ($apply) {
                    DB::table('samples')->where('id', $link->id)->update(['patient_id' => $target]);
                }
            }

            foreach ($this->crossCenterOrderItemPatients() as $link) {
                $target = $this->patientFor($link->owner_id, $link->patient_id, $apply);
                $rows[] = ['order item '.$link->order_item_id.' (order '.$link->order_id.')', $link->id, $link->patient_id, $link->owner_id, $target ?? '(new)'];
                if ($apply) {
                    $alreadyLinked = DB::table('order_item_patient')
                        ->where('order_item_id', $link->order_item_id)
                        ->where('patient_id', $target)
                        ->exists();

                    // The right patient is already on this item: the wrong link is just a stray.
                    $alreadyLinked
                        ? DB::table('order_item_patient')->where('id', $link->id)->delete()
                        : DB::table('order_item_patient')->where('id', $link->id)->update(['patient_id' => $target]);
                }
            }

            foreach ($this->crossCenterMainPatients() as $link) {
                $target = $this->patientFor($link->owner_id, $link->patient_id, $apply);
                $rows[] = ['order main patient', $link->id, $link->patient_id, $link->owner_id, $target ?? '(new)'];
                if ($apply) {
                    Order::whereKey($link->id)->update(['main_patient_id' => $target]);
                }
            }
        });

        $this->table(['Link', 'Row id', 'Wrong patient', 'Center user', 'Right patient'], $rows);
        $this->info(sprintf(
            '%d link(s) %s; %d patient(s) %s.',
            count($rows),
            $apply ? 'fixed' : 'to fix',
            count($this->copies),
            $apply ? 'copied into their center' : 'to copy into their center',
        ));

        if (! $apply && $rows) {
            $this->comment('Dry run: nothing was written. Run again with --apply.');
        }

        return self::SUCCESS;
    }

    /**
     * Samples whose patient belongs to a different user than the order(s) the
     * sample is on. The owner comes from the sample's order; a sample on no
     * order is judged by its collect request instead.
     */
    private function crossCenterSamples()
    {
        $owner = 'COALESCE(
            (SELECT o.user_id FROM order_item_sample ois
                JOIN order_items oi ON oi.id = ois.order_item_id
                JOIN orders o ON o.id = oi.order_id
                WHERE ois.sample_id = samples.id ORDER BY o.id LIMIT 1),
            (SELECT c.user_id FROM collect_requests c WHERE c.id = samples.collect_request_id)
        )';

        return DB::table('samples')
            ->join('patients', 'patients.id', '=', 'samples.patient_id')
            ->select('samples.id', 'samples.patient_id', DB::raw("$owner AS owner_id"))
            ->whereNotNull(DB::raw($owner))
            ->whereRaw("patients.user_id <> $owner")
            ->orderBy('samples.id')
            ->get();
    }

    private function crossCenterOrderItemPatients()
    {
        return DB::table('order_item_patient')
            ->join('order_items', 'order_items.id', '=', 'order_item_patient.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('patients', 'patients.id', '=', 'order_item_patient.patient_id')
            ->whereColumn('patients.user_id', '<>', 'orders.user_id')
            ->select('order_item_patient.id', 'order_item_patient.order_item_id', 'orders.id as order_id', 'order_item_patient.patient_id', 'orders.user_id as owner_id')
            ->orderBy('order_item_patient.id')
            ->get();
    }

    private function crossCenterMainPatients()
    {
        return DB::table('orders')
            ->join('patients', 'patients.id', '=', 'orders.main_patient_id')
            ->whereColumn('patients.user_id', '<>', 'orders.user_id')
            ->select('orders.id', 'orders.main_patient_id as patient_id', 'orders.user_id as owner_id')
            ->orderBy('orders.id')
            ->get();
    }

    /**
     * The owner's row for the same lab patient: matched by server_id, then by
     * id_no; copied from the wrong row when the owner has neither. In a dry run
     * a needed copy is reported as null.
     */
    private function patientFor(int $ownerId, int $wrongPatientId, bool $apply): ?int
    {
        $key = $ownerId.':'.$wrongPatientId;
        if (isset($this->copies[$key])) {
            return $this->copies[$key] ?: null;
        }

        $wrong = Patient::findOrFail($wrongPatientId);

        $match = null;
        if ($wrong->server_id) {
            $match = Patient::where('user_id', $ownerId)->where('server_id', $wrong->server_id)->orderBy('id')->first();
        }
        if (! $match && $wrong->id_no) {
            $match = Patient::where('user_id', $ownerId)->where('id_no', $wrong->id_no)->orderBy('id')->first();
        }
        if ($match) {
            return $match->id;
        }

        if (! $apply) {
            $this->copies[$key] = 0;

            return null;
        }

        $copy = $wrong->replicate();
        $copy->user_id = $ownerId;
        $copy->save();
        $this->copies[$key] = $copy->id;

        return $copy->id;
    }
}
