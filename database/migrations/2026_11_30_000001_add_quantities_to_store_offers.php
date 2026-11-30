<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('store_offers', function (Blueprint $table) {
            $table->unsignedInteger('buy_quantity')->nullable();
            $table->unsignedInteger('free_quantity')->nullable();
        });
    }

    public function down()
    {
        Schema::table('store_offers', function (Blueprint $table) {
            $table->dropColumn(['buy_quantity', 'free_quantity']);
        });
    }
};
