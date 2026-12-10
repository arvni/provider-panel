<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * A referrer (center) becomes its own record, owning the center's data, so a
 * center can have several users. The id is the LIS referrer id.
 *
 * Backfill: one row per users.referrer_id, from the center's user (the lowest
 * user id is the owner). sync:referrers keeps it up to date afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrers', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->json('meta')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $users = DB::table('users')->whereNotNull('referrer_id')->orderBy('id')->get();
        $now = now();
        foreach ($users->groupBy('referrer_id') as $referrerId => $group) {
            $owner = $group->first();
            if ($group->count() > 1) {
                Log::warning('Referrer has more than one user; the lowest id becomes the owner', [
                    'referrer_id' => $referrerId,
                    'user_ids' => $group->pluck('id')->all(),
                ]);
            }

            $meta = json_decode((string) $owner->meta, true) ?: [];
            DB::table('referrers')->insert([
                'id' => $referrerId,
                'name' => $owner->name,
                'email' => $owner->email,
                'phone' => $owner->mobile,
                'meta' => json_encode([
                    'billing' => $meta['billing'] ?? [],
                    'contact' => $meta['contact'] ?? [],
                ]),
                'active' => $owner->active,
                'owner_user_id' => $owner->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // An index, not a foreign key: users.referrer_id is the LIS id and may
        // arrive before the referrers row does (sync:referrers creates both).
        Schema::table('users', function (Blueprint $table) {
            $table->index('referrer_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['referrer_id']);
        });
        Schema::dropIfExists('referrers');
    }
};
