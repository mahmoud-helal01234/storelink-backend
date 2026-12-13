<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'apple_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('apple_id')->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('users', 'apple_id')) {
            return;
        }

        if (DB::table('users')->whereNotNull('apple_id')->exists()) {
            throw new RuntimeException('Apple identities must be migrated before removing apple_id.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['apple_id']);
            $table->dropColumn('apple_id');
        });
    }
};
