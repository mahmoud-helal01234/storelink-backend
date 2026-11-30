#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
live="$(realpath -- "$1")"
php="$2"
id="$3"
target="$4"
[[ "$live" == "$HOME/backend.shopround.net" && -f "$live/.env" && -x "$php" ]]
[[ "$id" =~ ^[0-9]+-[0-9]+$ && "$target" =~ ^[a-f0-9]{40}$ ]]
backup="$HOME/shopround_backups"
[[ -d "$backup" && "$(cat "$backup/deployed-sha")" == 431a874d5608971668349b0e4b10141aebb6ca5c ]]
archive="$backup/migrations-$id.tar.gz"
stage="$(mktemp -d "$backup/migration-stage-XXXXXXXX")"
opts=""
down=0
phase=PRECHECK
cleanup() {
  rc=$?
  if [[ -n "$opts" ]]; then rm -f -- "$opts"; fi
  if (( down )); then (cd "$live" && "$php" artisan up) >/dev/null 2>&1 || true; fi
  if (( rc != 0 )); then echo "BLOCKER=$phase"; fi
  exit "$rc"
}
trap cleanup EXIT
exec 9>"$backup/deploy.lock"
flock -n 9
tar -xzf "$archive" -C "$stage"
cd "$live"
[[ ! -f storage/framework/down ]]
files=(database/migrations/2024_11_18_015750_create_jobs_table.php database/migrations/2024_11_18_021702_create_jobs_table.php database/migrations/2025_05_02_094758_create_jobs_table.php database/migrations/2026_10_09_000000_protect_admin_users_from_deletion.php database/migrations/2026_10_09_000001_scope_promo_code_uniqueness_to_store.php database/migrations/2026_10_18_000000_allow_facebook_login_without_email.php database/migrations/2026_11_12_000002_create_store_category_table.php)
for f in "${files[@]}"; do
  [[ -f "$stage/$f" && -f "$live/$f" ]]
  "$php" -l "$stage/$f" >/dev/null
done
# Use effective DB config without exposing credentials.
helper="$stage/db-helper.php"
cat > "$helper" <<'PHP'
<?php
$root = $argv[1];
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$conn = Illuminate\Support\Facades\DB::connection();
$c = $conn->getConfig();
if ($conn->getDriverName() !== 'mysql' || !empty($c['prefix'])) exit(10);
if ($argv[2] === 'dump') {
    $db = $c['database'] ?? '';
    if (!is_string($db) || !preg_match('/^[A-Za-z0-9_-]+$/D', $db) || in_array($db, ['mysql','sys','information_schema','performance_schema'], true)) exit(11);
    $quote = static fn($v) => '"'.str_replace(["\\", "\"", "\n", "\r"], ["\\\\", "\\\"", "\\n", "\\r"], (string)$v).'"';
    $lines = "[client]\n";
    foreach (['host','port','username','password','unix_socket'] as $key) {
        if (!isset($c[$key]) || $c[$key] === '') continue;
        if (!is_scalar($c[$key])) exit(12);
        $option = ['username'=>'user','unix_socket'=>'socket'][$key] ?? $key;
        $lines .= $option.'='.$quote($c[$key])."\n";
    }
    file_put_contents($argv[3], $lines, LOCK_EX);
    chmod($argv[3], 0600);
    echo $db;
    exit;
}
$m = $app->make('migrator');
$pending = array_diff(array_keys($m->getMigrationFiles($root.'/database/migrations')), $m->getRepository()->getRan());
echo 'PENDING='.count($pending).PHP_EOL;
$allowed = array_map(fn($p)=>basename($p,'.php'), array_slice($argv,3));
foreach($pending as $p) {
    if (!in_array($p,$allowed,true)) { echo 'UNEXPECTED_MIGRATION='.$p.PHP_EOL; exit(13); }
}
if ($argv[2] === 'verify' && count($pending) !== 0) exit(14);
if ($argv[2] === 'verify') {
    $schema = Illuminate\Support\Facades\Schema::class;
    if (!$schema::hasColumns('store_offers',['category_id','buy_quantity','free_quantity'])
        || !$schema::hasColumns('users',['facebook_id','email'])
        || !$schema::hasColumn('promo_codes','store_id')) exit(15);
    $trigger = $conn->selectOne("SELECT COUNT(*) AS total FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='protect_admin_users_from_deletion'");
    if ((int)$trigger->total !== 1) exit(16);
    echo "SCHEMA=verified\n";
}
PHP
"$php" "$helper" "$live" inspect "${files[@]}"
phase=BACKUP
"$php" artisan down --retry=20 >/dev/null
down=1
opts="$(mktemp "$backup/mysql-options-XXXXXXXX")"
db="$("$php" "$helper" "$live" dump "$opts")"
dumpbin="$(command -v mysqldump || command -v mariadb-dump)"
dump="$backup/backend-db-before-reconcile-$id.sql.gz"
"$dumpbin" --defaults-extra-file="$opts" --single-transaction --quick --skip-lock-tables --no-tablespaces --triggers "$db" | gzip -c > "$dump"
gzip -t "$dump"
[[ "$(wc -c < "$dump")" -gt 100 ]]
rm -f -- "$opts"
opts=""
echo DB_BACKUP=verified
printf 'DB_BACKUP_BYTES=%s\n' "$(wc -c < "$dump" | tr -d '[:space:]')"
phase=INSTALL
tar -czf "$backup/migrations-before-$id.tar.gz" "${files[@]}"
for f in "${files[@]}"; do
  install -m 644 "$stage/$f" "$live/$f.new-$id"
  mv -f "$live/$f.new-$id" "$live/$f"
done
echo FILES=updated
phase=MIGRATION
# Do not bypass the migration ledger: run the ordinary full migration command.
if ! "$php" artisan migrate --force > "$stage/migrate.log" 2>&1; then
  grep -Eo 'SQLSTATE\[[A-Za-z0-9]+\]|[0-9]{4}_[0-9]{2}_[0-9]{2}_[0-9]{6}_[a-zA-Z0-9_]+' "$stage/migrate.log" | sort -u | sed 's/^/MIGRATION_ERROR=/' || true
  exit 1
fi
"$php" "$helper" "$live" verify
echo MIGRATION=complete
phase=CACHE
"$php" artisan config:clear >/dev/null
"$php" artisan route:clear >/dev/null
"$php" artisan view:clear >/dev/null
"$php" artisan config:cache >/dev/null
"$php" artisan route:cache >/dev/null
echo CACHE=rebuilt
"$php" artisan up >/dev/null
down=0
phase=SMOKE
for endpoint in category store client/offers; do
  code="$(curl -sS --max-time 15 -o "$stage/response" -w '%{http_code}' "https://backend.shopround.net/api/$endpoint?__migration=$id" -H 'Accept: application/json' -H 'Cache-Control: no-cache')"
  [[ "$code" == 200 ]]
  "$php" -r '$r=json_decode(file_get_contents($argv[1]),true); exit(is_array($r)&&($r["status"]??null)===true&&array_key_exists("data",$r)?0:1);' "$stage/response"
  echo "HTTP_${endpoint//\//_}=200"
done
printf '%s\n' "$target" > "$backup/migration-patch-sha"
rm -f -- "$archive"
echo MIGRATION_DEPLOY=success
