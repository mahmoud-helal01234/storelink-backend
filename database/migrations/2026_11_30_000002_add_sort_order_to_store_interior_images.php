<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('store_interior_images', 'sort_order')) {
            Schema::table('store_interior_images', function (Blueprint $table) {
                // Existing rows remain intact and are ordered by id as before.
                $table->unsignedInteger('sort_order')->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('store_interior_images', 'sort_order')) {
            Schema::table('store_interior_images', function (Blueprint $table) {
                $table->dropColumn('sort_order');
            });
        }
    }
};
