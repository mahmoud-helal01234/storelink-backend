<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->string('facebook_url')->nullable();
            $table->string('instagram_url')->nullable();
            $table->string('website_url')->nullable();
        });

        Schema::create('store_branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores', 'user_id')->cascadeOnDelete();
            $table->string('name_ar', 100);
            $table->string('name_en', 100);
            $table->decimal('lat', 10, 7);
            $table->decimal('long', 10, 7);
            $table->string('address_ar', 255);
            $table->string('address_en', 255);
            $table->string('phone', 20);
            $table->timestamps();
            $table->index(['store_id', 'id']);
        });

        Schema::create('store_interior_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores', 'user_id')->cascadeOnDelete();
            $table->string('image_path');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('store_interior_images');
        Schema::dropIfExists('store_branches');
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['description_ar', 'description_en', 'facebook_url', 'instagram_url', 'website_url']);
        });
    }
};
