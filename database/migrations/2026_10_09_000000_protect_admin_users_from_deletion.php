<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER protect_admin_users_from_deletion
                BEFORE DELETE ON users FOR EACH ROW WHEN OLD.role = 'admin'
                BEGIN SELECT RAISE(ABORT, 'Admin accounts cannot be deleted.'); END");
            return;
        }

        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Admin deletion protection requires MySQL or SQLite.');
        }

        $existing = DB::selectOne("SELECT ACTION_STATEMENT AS body, EVENT_OBJECT_TABLE AS table_name, ACTION_TIMING AS timing, EVENT_MANIPULATION AS event_name FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = 'protect_admin_users_from_deletion'");
        if ($existing) {
            $body = strtolower(preg_replace('/[\s`]+/', '', $existing->body));
            if ($existing->table_name !== 'users' || $existing->timing !== 'BEFORE' || $existing->event_name !== 'DELETE'
                || !str_contains($body, "ifold.role='admin'then") || !str_contains($body, "signalsqlstate'45000'")) {
                throw new RuntimeException('Existing admin protection trigger has an unexpected definition.');
            }
            return;
        }
        DB::unprepared("CREATE TRIGGER protect_admin_users_from_deletion
            BEFORE DELETE ON users FOR EACH ROW
            BEGIN
                IF OLD.role = 'admin' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Admin accounts cannot be deleted.';
                END IF;
            END");
    }

    public function down()
    {
        DB::unprepared('DROP TRIGGER IF EXISTS protect_admin_users_from_deletion');
    }
};
