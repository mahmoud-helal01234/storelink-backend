<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        // Older copies lack the store reference. Keep legacy rows unassigned.
        if (!Schema::hasColumn('promo_codes', 'store_id')) {
            Schema::table('promo_codes', fn (Blueprint $table) => $table->unsignedBigInteger('store_id')->nullable());
        }
        $indexes = collect(DB::select('SHOW INDEX FROM promo_codes'))->groupBy('Key_name');
        $target = $indexes->get('promo_codes_code_store_id_unique');
        if ($target && ($target->sortBy('Seq_in_index')->pluck('Column_name')->values()->all() !== ['code', 'store_id']
            || $target->contains(fn ($index) => (int) $index->Non_unique !== 0))) {
            throw new RuntimeException('Unexpected promo code index definition.');
        }
        if (!$target) {
            Schema::table('promo_codes', fn (Blueprint $table) => $table->unique(['code', 'store_id'], 'promo_codes_code_store_id_unique'));
        }
        // Drop only single-column UNIQUE indexes on code, after the replacement exists.
        foreach ($indexes as $name => $index) {
            if ($name !== 'PRIMARY' && $index->count() === 1 && $index->first()->Column_name === 'code'
                && (int) $index->first()->Non_unique === 0) {
                Schema::table('promo_codes', fn (Blueprint $table) => $table->dropUnique($name));
            }
        }
    }

    public function down()
    {
        // Rollback fails if different stores still share a code.
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->unique('code', 'promo_codes_code_unique');
            $table->dropUnique('promo_codes_code_store_id_unique');
        });
    }
};
