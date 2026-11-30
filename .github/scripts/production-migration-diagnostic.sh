set -euo pipefail
umask 077
php="$1"
cd "$HOME/backend.shopround.net"
log="$(find "$HOME/shopround_backups" -maxdepth 2 -path '*/migration-stage-*/migrate.log' -type f -printf '%T@ %p\n' | sort -nr | head -1 | cut -d' ' -f2-)"
[[ -f "$log" ]]
"$php" -r '
$s=file_get_contents($argv[1]);
preg_match_all("/(?:20[0-9]{2}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-zA-Z0-9_]+)/",$s,$m);
foreach(array_unique($m[0]) as $x) echo "MIGRATION_NAME=".$x.PHP_EOL;
preg_match_all("/SQLSTATE\[([A-Za-z0-9]+)\]/",$s,$m);
foreach(array_unique($m[1]) as $x) echo "SQLSTATE=".$x.PHP_EOL;
preg_match_all("/(?:SQLSTATE\[[^\]]+\].{0,100}?:\s*)([0-9]{3,5})\b/s",$s,$m);
foreach(array_unique($m[1]) as $x) echo "MYSQL_ERRNO=".$x.PHP_EOL;
foreach(["access denied"=>"ACCESS_DENIED","SUPER privilege"=>"SUPER_PRIVILEGE","TRIGGER command denied"=>"TRIGGER_DENIED","binary logging"=>"BINARY_LOGGING","Existing jobs table is incompatible"=>"JOBS_SCHEMA","Existing admin protection trigger has an unexpected definition"=>"TRIGGER_SCHEMA","Existing store_category primary key is incompatible"=>"PIVOT_SCHEMA","Existing store_category table is incompatible"=>"PIVOT_COLUMNS","Duplicate entry"=>"DUPLICATE","Unknown column"=>"UNKNOWN_COLUMN","already exists"=>"ALREADY_EXISTS","Syntax error"=>"SQL_SYNTAX","Permission denied"=>"FILE_PERMISSION","could not find driver"=>"DB_DRIVER","unexpected"=>"UNEXPECTED","No such file"=>"FILE_NOT_FOUND"] as $needle=>$reason) if(stripos($s,$needle)!==false) echo "REASON=".$reason.PHP_EOL;
' "$log"
"$php" -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$m=$app->make("migrator");
$p=array_diff(array_keys($m->getMigrationFiles("database/migrations")),$m->getRepository()->getRan());
echo "PENDING=".count($p).PHP_EOL;
foreach($p as $n) echo "PENDING_NAME=".$n.PHP_EOL;
$db=Illuminate\Support\Facades\DB::connection();
$t=$db->selectOne("SELECT COUNT(*) AS total FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='\''protect_admin_users_from_deletion'\''");
echo "TRIGGER=".$t->total.PHP_EOL;
echo "PROMO_STORE_ID=".(Illuminate\Support\Facades\Schema::hasColumn("promo_codes","store_id")?"yes":"no").PHP_EOL;
$pk=collect($db->select("SHOW INDEX FROM store_category WHERE Key_name = '\''PRIMARY'\''"))->sortBy("Seq_in_index")->pluck("Column_name")->values()->all();
echo "PIVOT_PK=".($pk===["store_id","category_id"]?"expected":"other").PHP_EOL;
'
echo CHECK=complete
