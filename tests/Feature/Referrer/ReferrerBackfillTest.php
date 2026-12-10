<?php

namespace Tests\Feature\Referrer;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The referrer migrations run over existing data: each center user's records
 * get that user's center, staff records stay without one, and the center's
 * test list is copied from the user's.
 */
class ReferrerBackfillTest extends TestCase
{
    use DatabaseMigrations;

    public function test_existing_records_are_given_their_users_center(): void
    {
        // Back to just before the referrers table, wherever later migrations stand.
        $steps = DB::table('migrations')->where('migration', '>=', '2026_12_10_000001_create_referrers_table')->count();
        Artisan::call('migrate:rollback', ['--step' => $steps]);

        $now = now();
        $user = fn (string $name, ?int $referrerId) => DB::table('users')->insertGetId([
            'name' => $name, 'email' => "$name@example.com", 'userName' => $name, 'password' => 'x',
            'meta' => json_encode(['billing' => ['vat' => $name], 'contact' => []]),
            'referrer_id' => $referrerId, 'active' => true, 'mobile' => '1', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $center = $user('center', 42);
        $staff = $user('staff', null);

        $patient = fn (int $userId) => DB::table('patients')->insertGetId([
            'user_id' => $userId, 'fullName' => 'P', 'nationality' => 'IR', 'dateOfBirth' => '1990-01-01',
            'gender' => '1', 'consanguineousParents' => '0', 'isFetus' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $centerPatient = $patient($center);
        $staffPatient = $patient($staff);
        $order = fn (int $userId) => DB::table('orders')->insertGetId([
            'user_id' => $userId, 'status' => 'processing', 'step' => 'patient details', 'files' => '[]',
            'orderForms' => '[]', 'consents' => '[]', 'patient_ids' => '[]', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $centerOrder = $order($center);
        $staffOrder = $order($staff);
        $testId = DB::table('tests')->insertGetId(['name' => 'T', 'code' => 'T', 'shortName' => 'T', 'description' => 'T', 'turnaroundTime' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('test_user')->insert(['user_id' => $center, 'test_id' => $testId]);

        Artisan::call('migrate');

        $referrer = DB::table('referrers')->where('id', 42)->first();
        $this->assertSame('center', $referrer->name);
        $this->assertSame($center, (int) $referrer->owner_user_id);
        $this->assertSame(['vat' => 'center'], json_decode($referrer->meta, true)['billing']);
        $this->assertSame(1, DB::table('referrers')->count());

        $this->assertSame(42, (int) DB::table('orders')->where('id', $centerOrder)->value('referrer_id'));
        $this->assertNull(DB::table('orders')->where('id', $staffOrder)->value('referrer_id'));
        $this->assertSame(42, (int) DB::table('patients')->where('id', $centerPatient)->value('referrer_id'));
        $this->assertNull(DB::table('patients')->where('id', $staffPatient)->value('referrer_id'));
        $this->assertTrue(DB::table('referrer_test')->where(['referrer_id' => 42, 'test_id' => $testId])->exists());
    }
}
