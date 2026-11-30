<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('store_category')) {
            if (!Schema::hasColumns('store_category', ['store_id', 'category_id'])) {
                throw new RuntimeException('Existing store_category table is incompatible.');
            }
            // Validate the existing pivot's composite primary key, not just its name.
            if (DB::getDriverName() === 'mysql') {
                $primary = collect(DB::select("SHOW INDEX FROM store_category WHERE Key_name = 'PRIMARY'"))
                    ->sortBy('Seq_in_index')->pluck('Column_name')->values()->all();
                if ($primary !== ['store_id', 'category_id']) {
                    throw new RuntimeException('Existing store_category primary key is incompatible.');
                }
            }
            return;
        }
        Schema::create('store_category', function (Blueprint $table) {
            $table->foreignId('store_id')->constrained('stores', 'user_id')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->primary(['store_id', 'category_id']);
        });
    }

    public function down()
    {
        throw new RuntimeException('Do not drop the adopted store-category pivot during rollback.');
    }
};
