<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('store_category', function (Blueprint $table) {
            $table->foreignId('store_id')->constrained('stores', 'user_id')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->primary(['store_id', 'category_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('store_category');
    }
};
