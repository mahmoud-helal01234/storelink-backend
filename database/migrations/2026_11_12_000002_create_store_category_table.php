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
            // The existing deployment may have a surrogate primary key.
            // Either primary or unique composite key enforces the pivot invariant.
            if (DB::getDriverName() === 'mysql') {
                $indexes = collect(DB::select('SHOW INDEX FROM store_category'))->groupBy('Key_name');
                $unique = $indexes->contains(function ($index) {
                    $columns = $index->pluck('Column_name')->sort()->values()->all();
                    return $columns === ['category_id', 'store_id']
                        && !$index->contains(fn ($part) => (int) $part->Non_unique !== 0);
                });
                if (!$unique) {
                    if (DB::table('store_category')->select('store_id', 'category_id')
                        ->groupBy('store_id', 'category_id')->havingRaw('COUNT(*) > 1')->exists()) {
                        throw new RuntimeException('Duplicate category assignments must be reconciled before adding a unique key.');
                    }
                    Schema::table('store_category', fn (Blueprint $table) => $table->unique(['store_id', 'category_id'], 'store_category_store_id_category_id_unique'));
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
