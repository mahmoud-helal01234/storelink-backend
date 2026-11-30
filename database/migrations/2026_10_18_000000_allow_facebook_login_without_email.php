<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        $email = DB::selectOne("SELECT IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email'");
        if (!$email) {
            throw new RuntimeException('Users email column is missing.');
        }
        if ($email->nullable !== 'YES') {
            DB::statement('ALTER TABLE users MODIFY email VARCHAR(255) NULL');
        }
        if (!Schema::hasColumn('users', 'facebook_id')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('facebook_id')->nullable());
        }
        $indexes = collect(DB::select('SHOW INDEX FROM users'))->groupBy('Key_name');
        $hasUnique = $indexes->contains(fn ($index) => $index->count() === 1
            && $index->first()->Column_name === 'facebook_id' && (int) $index->first()->Non_unique === 0);
        if (!$hasUnique) {
            Schema::table('users', fn (Blueprint $table) => $table->unique('facebook_id'));
        }
    }

    public function down()
    {
        // Refuse to discard identities or invalidate accounts created without email.
        if (DB::table('users')->whereNull('email')->exists()
            || DB::table('users')->whereNotNull('facebook_id')->exists()) {
            throw new RuntimeException('Migrate Facebook identities and fill missing emails before rolling back.');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['facebook_id']);
            $table->dropColumn('facebook_id');
        });
        DB::statement('ALTER TABLE users MODIFY email VARCHAR(255) NOT NULL');
    }
};
