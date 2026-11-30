<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (config('app.env') !== 'testing' || DB::connection()->getDatabaseName() !== 'shopround_migration_test') {
    throw new RuntimeException('Not the isolated test database.');
}
$paths = explode(' ', 'database/migrations/2024_11_18_015750_create_jobs_table.php database/migrations/2024_11_18_021702_create_jobs_table.php database/migrations/2025_05_02_094758_create_jobs_table.php database/migrations/2026_10_09_000000_protect_admin_users_from_deletion.php database/migrations/2026_10_09_000001_scope_promo_code_uniqueness_to_store.php database/migrations/2026_10_18_000000_allow_facebook_login_without_email.php database/migrations/2026_11_12_000002_create_store_category_table.php');
function check(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
if ($argv[1] === 'fixture') {
    DB::statement("CREATE TABLE users (id BIGINT UNSIGNED PRIMARY KEY, role VARCHAR(20), email VARCHAR(255) NOT NULL, facebook_id VARCHAR(255) NULL)");
    DB::statement("CREATE TABLE stores (user_id BIGINT UNSIGNED PRIMARY KEY)");
    DB::statement("CREATE TABLE categories (id BIGINT UNSIGNED PRIMARY KEY)");
    DB::statement("CREATE TABLE promo_codes (id BIGINT UNSIGNED PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE)");
    DB::statement("CREATE TABLE store_category (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, store_id BIGINT UNSIGNED NOT NULL, category_id BIGINT UNSIGNED NOT NULL)");
    (require $paths[0])->up();
    DB::table('jobs')->insert(['queue'=>'default','payload'=>'{}','attempts'=>0,'available_at'=>1,'created_at'=>1]);
    DB::table('users')->insert([['id'=>1,'role'=>'admin','email'=>'admin@example.test'],['id'=>2,'role'=>'client','email'=>'client@example.test']]);
    DB::table('promo_codes')->insert(['id'=>1,'code'=>'KEEP']);
    DB::table('store_category')->insert(['store_id'=>1,'category_id'=>1]);
    exit;
}
foreach ($paths as $path) {
    // Re-running up() must be safe even with the objects already present.
    (require $path)->up();
}
check(DB::table('jobs')->count() === 1, 'Job was lost');
check(DB::table('store_category')->count() === 1, 'Category link was lost');
check(DB::table('store_category')->value('id') === 1, 'Existing pivot primary key was lost');
try { DB::table('store_category')->insert(['store_id'=>1,'category_id'=>1]); throw new RuntimeException('Duplicate category assignment accepted'); }
catch (Illuminate\Database\QueryException $e) { check(($e->errorInfo[1]??0) === 1062,'Wrong pivot error'); }
check(DB::table('promo_codes')->where('code','KEEP')->count() === 1, 'Promo was lost');
check(Schema::hasColumn('promo_codes','store_id'), 'Store reference missing');
DB::table('promo_codes')->insert([['id'=>2,'code'=>'X','store_id'=>1],['id'=>3,'code'=>'X','store_id'=>2]]);
try { DB::table('promo_codes')->insert(['id'=>4,'code'=>'X','store_id'=>1]); throw new RuntimeException('Duplicate accepted'); }
catch (Illuminate\Database\QueryException $e) { check(($e->errorInfo[1]??0) === 1062,'Wrong error'); }
DB::table('users')->insert(['id'=>3,'role'=>'client','email'=>null,'facebook_id'=>'test-facebook']);
try { DB::table('users')->insert(['id'=>4,'role'=>'client','email'=>null,'facebook_id'=>'test-facebook']); throw new RuntimeException('Duplicate Facebook ID accepted'); }
catch (Illuminate\Database\QueryException $e) { check(($e->errorInfo[1]??0) === 1062,'Wrong error'); }
try { DB::table('users')->where('id',1)->delete(); throw new RuntimeException('Admin deletion accepted'); }
catch (Illuminate\Database\QueryException $e) { check(($e->errorInfo[0]??'') === '45000','Wrong trigger error'); }
check(DB::table('users')->where('id',1)->exists(),'Admin lost');
check(DB::table('users')->where('id',2)->delete()===1,'Client deletion blocked');
check(DB::table('migrations')->count()===7,'Ledger incomplete');
echo "MySQL migration fixture and constraints passed\n";
