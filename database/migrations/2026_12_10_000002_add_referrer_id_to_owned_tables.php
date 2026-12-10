<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Center data is owned by the referrer; user_id stays as "created by".
 *
 * Backfilled from the creating user's referrer_id. Records made by a user with
 * no referrer (BION staff) keep referrer_id null and stay staff-only. Samples
 * have no user_id and follow their order, so they get no column.
 */
return new class extends Migration
{
    public const TABLES = [
        'orders',
        'patients',
        'pre_orders',
        'pre_order_actions',
        'collect_requests',
        'order_materials',
        'materials',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Indexed, no foreign key: it is the LIS referrer id, copied from the user.
                $table->unsignedBigInteger('referrer_id')->nullable()->after('user_id')->index();
            });

            DB::table($name)
                ->whereNotNull('user_id')
                ->update([
                    'referrer_id' => DB::raw("(SELECT users.referrer_id FROM users WHERE users.id = {$name}.user_id)"),
                ]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['referrer_id']);
                $table->dropColumn('referrer_id');
            });
        }
    }
};
