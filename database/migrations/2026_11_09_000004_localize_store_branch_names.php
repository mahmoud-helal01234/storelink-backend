<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('store_branches', 'name')
            && !Schema::hasColumn('store_branches', 'name_en')
            && !Schema::hasColumn('store_branches', 'name_ar')) {
            Schema::table('store_branches', function (Blueprint $table) {
                $table->string('name_en', 100)->nullable();
                $table->string('name_ar', 100)->nullable();
            });

            DB::table('store_branches')->update([
                'name_en' => DB::raw('`name`'),
                'name_ar' => DB::raw('`name`'),
            ]);

            DB::statement('ALTER TABLE `store_branches` MODIFY `name_en` VARCHAR(100) NOT NULL, MODIFY `name_ar` VARCHAR(100) NOT NULL');

            Schema::table('store_branches', function (Blueprint $table) {
                $table->dropColumn('name');
            });
        }
    }

    public function down()
    {
        if (!Schema::hasColumn('store_branches', 'name')
            && Schema::hasColumn('store_branches', 'name_en')
            && Schema::hasColumn('store_branches', 'name_ar')) {
            Schema::table('store_branches', function (Blueprint $table) {
                $table->string('name', 100)->nullable();
            });

            DB::table('store_branches')->update([
                'name' => DB::raw('COALESCE(`name_en`, `name_ar`)'),
            ]);

            DB::statement('ALTER TABLE `store_branches` MODIFY `name` VARCHAR(100) NOT NULL');

            Schema::table('store_branches', function (Blueprint $table) {
                $table->dropColumn(['name_en', 'name_ar']);
            });
        }
    }
};
