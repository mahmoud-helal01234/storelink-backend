<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('store_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores', 'user_id')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['store_id', 'client_id']);
        });

        Schema::create('store_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores', 'user_id')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'client_id']);
            $table->index(['store_id', 'rating']);
        });

        Schema::create('store_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores', 'user_id')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('image')->nullable();
            $table->text('details');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->enum('offer_type', ['percentage', 'price', 'pieces']);
            $table->decimal('display_value', 10, 2);
            $table->timestamps();
            $table->index(['store_id', 'starts_at', 'ends_at']);
        });

        Schema::create('store_offer_branches', function (Blueprint $table) {
            $table->foreignId('store_offer_id')->constrained('store_offers')->cascadeOnDelete();
            $table->foreignId('store_branch_id')->constrained('store_branches')->cascadeOnDelete();
            $table->primary(['store_offer_id', 'store_branch_id']);
        });

        Schema::create('store_offer_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_offer_id')->constrained('store_offers')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('visitor_id', 100);
            $table->enum('event', ['view', 'click']);
            $table->timestamps();
            $table->unique(['store_offer_id', 'visitor_id', 'event']);
        });

        Schema::create('store_activity_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores', 'user_id')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('visitor_id', 100);
            $table->enum('event', ['view', 'facebook_click', 'instagram_click', 'website_click', 'whatsapp_click', 'phone_click', 'location_click']);
            $table->timestamps();
            $table->index(['store_id', 'event']);
        });

        Schema::create('store_offer_notification_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_offer_id')->constrained('store_offers')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('sent_at');
            $table->unique(['store_offer_id', 'client_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('store_offer_notification_recipients');
        Schema::dropIfExists('store_activity_events');
        Schema::dropIfExists('store_offer_interactions');
        Schema::dropIfExists('store_offer_branches');
        Schema::dropIfExists('store_offers');
        Schema::dropIfExists('store_reviews');
        Schema::dropIfExists('store_follows');
    }
};
