<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mobile_password_recoveries', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->string('code_hash', 64)->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->string('password_hash', 64);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at');
            $table->timestamp('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_password_recoveries');
    }
};
