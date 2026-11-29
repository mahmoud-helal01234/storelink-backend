<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $this->localizeLegacyColumn('stores', 'address', ['address_ar', 'address_en'], 'string', 255, false);
        $this->localizeLegacyColumn('stores', 'description', ['description_ar', 'description_en'], 'text', null, true);
        $this->localizeLegacyColumn('store_branches', 'address', ['address_ar', 'address_en'], 'string', 255, false);
        $this->localizeLegacyColumn('store_offers', 'name', ['name_ar', 'name_en'], 'string', 150, false);
        $this->localizeLegacyColumn('store_offers', 'details', ['details_ar', 'details_en'], 'text', null, false);
    }

    public function down()
    {
        $this->mergeLocalizedColumns('store_offers', ['name_ar', 'name_en'], 'name', 'string', 150);
        $this->mergeLocalizedColumns('store_offers', ['details_ar', 'details_en'], 'details', 'text');
        $this->mergeLocalizedColumns('store_branches', ['address_ar', 'address_en'], 'address', 'string', 255);
        $this->mergeLocalizedColumns('stores', ['description_ar', 'description_en'], 'description', 'text');
        $this->mergeLocalizedColumns('stores', ['address_ar', 'address_en'], 'address', 'string', 255);
    }

    private function localizeLegacyColumn($tableName, $legacyColumn, array $localizedColumns, $type, $length = null, $nullable = false)
    {
        if (!Schema::hasColumn($tableName, $legacyColumn)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName, $localizedColumns, $type, $length) {
            foreach ($localizedColumns as $columnName) {
                if (Schema::hasColumn($tableName, $columnName)) {
                    continue;
                }

                if ($type === 'text') {
                    $table->text($columnName)->nullable();
                } else {
                    $table->string($columnName, $length)->nullable();
                }
            }
        });

        foreach ($localizedColumns as $columnName) {
            DB::table($tableName)->whereNull($columnName)->update([
                $columnName => DB::raw('`' . $legacyColumn . '`'),
            ]);

            if (!$nullable) {
                $sqlType = $type === 'text' ? 'TEXT' : 'VARCHAR(' . (int) $length . ')';
                DB::statement('ALTER TABLE `' . $tableName . '` MODIFY `' . $columnName . '` ' . $sqlType . ' NOT NULL');
            }
        }

        Schema::table($tableName, function (Blueprint $table) use ($legacyColumn) {
            $table->dropColumn($legacyColumn);
        });
    }

    private function mergeLocalizedColumns($tableName, array $localizedColumns, $legacyColumn, $type, $length = null)
    {
        if (Schema::hasColumn($tableName, $legacyColumn)
            || !Schema::hasColumn($tableName, $localizedColumns[0])
            || !Schema::hasColumn($tableName, $localizedColumns[1])) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($legacyColumn, $type, $length) {
            if ($type === 'text') {
                $table->text($legacyColumn)->nullable();
            } else {
                $table->string($legacyColumn, $length)->nullable();
            }
        });

        DB::table($tableName)->update([
            $legacyColumn => DB::raw('COALESCE(`' . $localizedColumns[1] . '`, `' . $localizedColumns[0] . '`)'),
        ]);

        Schema::table($tableName, function (Blueprint $table) use ($localizedColumns) {
            $table->dropColumn($localizedColumns);
        });
    }
};
