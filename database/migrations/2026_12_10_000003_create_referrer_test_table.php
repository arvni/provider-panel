<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tests a center may order belong to the center, not to one user.
 * Copied from test_user, which stays (unused for center users) so Phase 2
 * can reuse it as an optional per-user subset.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrer_test', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('referrer_id');
            $table->foreignId('test_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['referrer_id', 'test_id']);
        });

        DB::statement('
            INSERT INTO referrer_test (referrer_id, test_id, created_at, updated_at)
            SELECT DISTINCT users.referrer_id, test_user.test_id, NOW(), NOW()
            FROM test_user
            JOIN users ON users.id = test_user.user_id
            WHERE users.referrer_id IS NOT NULL
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('referrer_test');
    }
};
