<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_reviews', function (Blueprint $table) {
            $table->dropUnique(['store_id', 'client_id']);
            $table->index(['store_id', 'client_id'], 'store_reviews_store_client_idx');
        });
    }

    public function down(): void
    {
        Schema::table('store_reviews', function (Blueprint $table) {
            $table->dropIndex('store_reviews_store_client_idx');
            $table->unique(['store_id', 'client_id']);
        });
    }
};
