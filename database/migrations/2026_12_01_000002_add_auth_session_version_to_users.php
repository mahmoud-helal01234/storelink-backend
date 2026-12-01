<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'auth_session_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('auth_session_version', 32)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'auth_session_version')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('auth_session_version');
            });
        }
    }
};
