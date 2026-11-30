set -euo pipefail
umask 077
cd "$HOME/backend.shopround.net"
stage="$HOME/.shopround-stage-46489390414-1"
test -d "$stage/database/migrations"
"$1" -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$m=$app->make("migrator");
$pending=array_diff(array_keys($m->getMigrationFiles($argv[1]."/database/migrations")),$m->getRepository()->getRan());
foreach($pending as $p) echo "PENDING_NAME=".$p.PHP_EOL;
foreach(["jobs","stores","store_branches","store_offers","store_category","store_reviews","store_follows","store_activity_events","store_offer_interactions","store_offer_notification_recipients","store_interior_images","notifications","promo_codes","users"] as $t) {
 echo "TABLE_".$t."=".(Illuminate\Support\Facades\Schema::hasTable($t)?"yes":"no").PHP_EOL;
}
foreach(["users"=>["facebook_id","email"],"stores"=>["address","address_ar","address_en","description","description_ar","description_en","facebook_url"],"store_branches"=>["name","name_ar","name_en","address","address_ar","address_en"],"store_offers"=>["name","name_ar","name_en","details","details_ar","details_en","category_id","buy_quantity","free_quantity"],"notifications"=>["read_at"]] as $t=>$cols) {
 foreach($cols as $c) echo "COLUMN_".$t."_".$c."=".(Illuminate\Support\Facades\Schema::hasColumn($t,$c)?"yes":"no").PHP_EOL;
}
echo "CHECK=complete\n";
' "$stage"
