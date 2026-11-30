#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
live="$(realpath -- "$1")"
php="$2"
id="$3"
target="$4"
[[ "$live" == "$HOME/backend.shopround.net" && -d "$live" && -f "$live/.env" && -x "$php" ]]
[[ "$id" =~ ^[0-9]+-[0-9]+$ && "$target" =~ ^[a-f0-9]{40}$ ]]
backups="$HOME/shopround_backups"
archive="$backups/release-$id.tar.gz"
stage="$HOME/.shopround-stage-$id"
old="$backups/backend-before-$id"
[[ -f "$archive" && ! -e "$stage" && ! -e "$old" ]]
command -v flock >/dev/null
exec 9>"$backups/deploy.lock"
flock -n 9 || { echo BLOCKER=DEPLOY_LOCKED; exit 1; }
[[ "$(stat -c %d "$live")" == "$(stat -c %d "$backups")" ]]
mkdir -m 700 "$stage"
swapped=0
installing=0
down=0
success=0
phase=STAGING
# Preserve cPanel document-root inode, group, access rules, and live storage.
# Move only runtime children; keep protected root items in place.
protected_root() {
  case "$1" in
    .env|.htaccess|.user.ini|php.ini|storage|.well-known|images|stores|uploads) return 0 ;;
    *) return 1 ;;
  esac
}
move_runtime() {
  local from="$1" to="$2" item name
  shopt -s dotglob nullglob
  for item in "$from"/*; do
    name="${item##*/}"
    if protected_root "$name"; then continue; fi
    [[ ! -e "$to/$name" && ! -L "$to/$name" ]] || return 1
    mv -- "$item" "$to/" || return 1
  done
}
cleanup() {
  rc=$?
  if (( success == 0 )); then
    echo "BLOCKER=$phase"
    if (( swapped == 1 )) && [[ -d "$old" ]]; then
      failed="$backups/backend-failed-$id"
      if (( installing == 1 )); then
        if mkdir -m 700 "$failed" && move_runtime "$live" "$failed" && move_runtime "$old" "$live"; then
          echo ROLLBACK=code_restored
        else
          echo ROLLBACK=restore_failed
        fi
      elif move_runtime "$old" "$live"; then
        echo ROLLBACK=code_restored
      else
        echo ROLLBACK=restore_failed
      fi
    fi
    if (( down == 1 )) && [[ -f "$live/artisan" ]]; then
      (cd "$live" && "$php" artisan up) >/dev/null 2>&1 || true
    fi
  fi
  exit "$rc"
}
trap cleanup EXIT
tar -xpzf "$archive" -C "$stage"
# Keep server-local configuration, credentials and web-server settings unchanged.
cp -a "$live/.env" "$stage/.env"
cp -a "$live/config/." "$stage/config/"
for f in .htaccess .user.ini php.ini; do
  [[ ! -f "$live/$f" ]] || cp -a "$live/$f" "$stage/$f"
  [[ ! -f "$live/public/$f" ]] || cp -a "$live/public/$f" "$stage/public/$f"
done
[[ -f "$stage/.htaccess" && -f "$stage/public/index.php" ]]
# Never copy database dumps, source ZIPs or arbitrary root files into the web root.
# Keep existing public assets, not old executable PHP source. Explicit directories
# with uploads retain their original contents and paths, including file metadata.
copy_assets() {
  for dir in images stores uploads .well-known; do
    if [[ -d "$live/public/$dir" ]]; then
      mkdir -p "$stage/public/$dir"
      cp -a "$live/public/$dir/." "$stage/public/$dir/"
    fi
  done
  for dir in images stores uploads .well-known; do
    if [[ -d "$live/$dir" ]]; then
      mkdir -p "$stage/$dir"
      cp -a "$live/$dir/." "$stage/$dir/"
    fi
  done
  if [[ -L "$live/public/storage" ]]; then
    # A link into the old application's storage must point at the new copy.
    resolved="$(realpath "$live/public/storage")"
    [[ "$resolved" == "$live/storage/app/public" ]] || return 1
    ln -s ../storage/app/public "$stage/public/storage"
  elif [[ -d "$live/public/storage" ]]; then
    mkdir -p "$stage/public/storage"
    cp -a "$live/public/storage/." "$stage/public/storage/"
  fi
}
copy_assets
cp -a "$live/storage/." "$stage/storage/"
mkdir -p "$stage/bootstrap/cache" "$stage/storage/framework/cache/data" "$stage/storage/framework/sessions" "$stage/storage/framework/views" "$stage/storage/logs"
# Generated Composer metadata must be regenerated on the server.
(cd "$stage" && "$php" artisan package:discover --ansi >/dev/null)
"$php" -r 'require $argv[1]."/vendor/composer/platform_check.php";' "$stage"
echo CONFIG=preserved
echo STAGE=ready

# Inspect effective Laravel DB configuration and pending migrations without
# printing credentials. The only expected pending migration is additive.
phase=DATABASE_PREFLIGHT
helper="$backups/db-helper-$id.php"
cat > "$helper" <<'PHP'
<?php
$root = $argv[1];
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$conn = Illuminate\Support\Facades\DB::connection();
$c = $conn->getConfig();
if ($conn->getDriverName() !== 'mysql' || !empty($c['prefix'])) { exit(10); }
if (!Illuminate\Support\Facades\Schema::hasTable('migrations')) { exit(11); }
$identity = hash('sha256', json_encode([$c['host'] ?? '', $c['port'] ?? '', $c['unix_socket'] ?? '', $c['database'] ?? '']));
if ($argv[2] === 'identity') { echo $identity; exit; }
if ($argv[2] === 'inspect') {
    $m = $app->make('migrator');
    $ran = $m->getRepository()->getRan();
    $pending = array_diff(array_keys($m->getMigrationFiles($root.'/database/migrations')), $ran);
    echo 'PENDING='.count($pending).PHP_EOL;
    $approved = ['2026_11_12_000001_add_category_to_store_offers', '2026_11_30_000001_add_quantities_to_store_offers'];
    // Confirmed inherited ledger debt. Do not mark these applied or execute
    // them implicitly: several schema objects already exist.
    $deferred = [
        '2024_11_18_015750_create_jobs_table',
        '2024_11_18_021702_create_jobs_table',
        '2025_05_02_094758_create_jobs_table',
        '2026_10_09_000000_protect_admin_users_from_deletion',
        '2026_10_09_000001_scope_promo_code_uniqueness_to_store',
        '2026_10_18_000000_allow_facebook_login_without_email',
        '2026_11_12_000002_create_store_category_table',
    ];
    foreach ($pending as $name) {
        if (!in_array($name, array_merge($approved, $deferred), true)) {
            echo 'UNEXPECTED_MIGRATION='.$name.PHP_EOL; exit(12);
        }
    }
    echo 'DEFERRED='.count(array_intersect($pending, $deferred)).PHP_EOL;
    if (!Illuminate\Support\Facades\Schema::hasColumns('jobs', ['id','queue','payload','attempts','reserved_at','available_at','created_at'])
        || !Illuminate\Support\Facades\Schema::hasColumns('store_category', ['store_id','category_id'])
        || !Illuminate\Support\Facades\Schema::hasColumn('users', 'facebook_id')) { exit(18); }
    foreach (['store_offers','store_offer_branches','store_follows','store_reviews','store_activity_events','store_offer_interactions','store_offer_notification_recipients','store_branches','store_category','store_interior_images','notifications'] as $table) {
        if (!Illuminate\Support\Facades\Schema::hasTable($table)) { exit(13); }
    }
    if (!Illuminate\Support\Facades\Schema::hasColumns('store_offers', ['name_ar','name_en','details_ar','details_en','store_id'])) { exit(14); }
    exit;
}
if ($argv[2] === 'dump') {
    $db = $c['database'] ?? '';
    if (!is_string($db) || !preg_match('/^[A-Za-z0-9_-]+$/D', $db) || in_array($db, ['mysql','sys','information_schema','performance_schema'], true)) { exit(15); }
    $quote = static fn($v) => '"'.str_replace(["\\", "\"", "\n", "\r"], ["\\\\", "\\\"", "\\n", "\\r"], (string)$v).'"';
    $lines = "[client]\n";
    foreach (['host','port','username','password','unix_socket'] as $key) {
        if (!isset($c[$key]) || $c[$key] === '') { continue; }
        if (!is_scalar($c[$key])) { exit(16); }
        $option = ['username'=>'user','unix_socket'=>'socket'][$key] ?? $key;
        $lines .= $option.'='.$quote($c[$key])."\n";
    }
    file_put_contents($argv[3], $lines, LOCK_EX);
    chmod($argv[3], 0600);
    echo $db;
    exit;
}
if ($argv[2] === 'schema') {
    exit(Illuminate\Support\Facades\Schema::hasColumns('store_offers',['category_id','buy_quantity','free_quantity']) ? 0 : 17);
}
if ($argv[2] === 'cache') {
    echo config('cache.default') === 'file' || config('cache.default') === 'array' ? 'local' : 'shared';
}
PHP
[[ "$("$php" "$helper" "$live" identity)" == "$("$php" "$helper" "$stage" identity)" ]]
"$php" "$helper" "$stage" inspect

# Maintenance mode limits writes during database backup and cutover.
phase=MAINTENANCE
(cd "$live" && "$php" artisan down --retry=30 >/dev/null)
down=1
echo MAINTENANCE=enabled
phase=DATABASE_BACKUP
opts="$(mktemp "$backups/mysql-options-XXXXXXXX")"
db="$("$php" "$helper" "$stage" dump "$opts")"
dumpbin="$(command -v mysqldump || command -v mariadb-dump)"
dump="$backups/backend-db-$id.sql.gz"
if ! "$dumpbin" --defaults-extra-file="$opts" --single-transaction --quick --skip-lock-tables --no-tablespaces "$db" | gzip -c > "$dump"; then
  rm -f -- "$opts"
  exit 1
fi
rm -f -- "$opts"
gzip -t "$dump"
[[ "$(wc -c < "$dump")" -gt 100 ]]
echo DB_BACKUP=verified
printf 'DB_BACKUP_BYTES=%s\n' "$(wc -c < "$dump" | tr -d '[:space:]')"
# Refresh preserved data once maintenance mode is enabled.
phase=FILES
cp -a "$live/storage/." "$stage/storage/"
# Avoid re-creating an existing storage symlink.
for dir in images stores uploads .well-known; do
  for parent in '' public/; do
    if [[ -d "$live/$parent$dir" ]]; then
      mkdir -p "$stage/$parent$dir"
      cp -a "$live/$parent$dir/." "$stage/$parent$dir/"
    fi
  done
done
# Preserve any additional media outside the conventional upload directories.
while IFS= read -r -d '' asset; do
  rel="${asset#"$live/public/"}"
  mkdir -p -- "$stage/public/$(dirname -- "$rel")"
  cp -a -- "$asset" "$stage/public/$rel"
done < <(find "$live/public" -type f \( -iname '*.jpg' -o -iname '*.jpeg' -o -iname '*.png' -o -iname '*.gif' -o -iname '*.webp' -o -iname '*.avif' -o -iname '*.svg' -o -iname '*.pdf' -o -iname '*.mp4' \) -print0)
# Keep original document root itself, not merely its mode. cPanel may
# assign a web-server group that an SSH account cannot reproduce.
mkdir -m 700 "$old"
for item in .env .htaccess .user.ini php.ini storage .well-known images stores uploads; do
  if [[ -e "$live/$item" || -L "$live/$item" ]]; then
    cp -a -- "$live/$item" "$old/"
  fi
done
swapped=1
move_runtime "$live" "$old"
installing=1
move_runtime "$stage" "$live"
echo FILES=swapped
cd "$live"
phase=MIGRATION
"$php" artisan config:clear >/dev/null
"$php" artisan route:clear >/dev/null
"$php" artisan view:clear >/dev/null
"$php" artisan migrate --force \
  --path=database/migrations/2026_11_12_000001_add_category_to_store_offers.php \
  --path=database/migrations/2026_11_30_000001_add_quantities_to_store_offers.php >/dev/null
"$php" "$helper" "$live" schema
echo MIGRATION=complete
phase=CACHE
if [[ "$("$php" "$helper" "$live" cache)" == local ]]; then
  "$php" artisan cache:clear >/dev/null
  echo CACHE=cleared
else
  echo CACHE=shared_store_skipped
fi
if "$php" artisan config:cache >/dev/null 2>&1; then
  echo CONFIG_CACHE=ready
else
  "$php" artisan config:clear >/dev/null
  echo CONFIG_CACHE=skipped
fi
if "$php" artisan view:cache >/dev/null 2>&1; then
  echo VIEW_CACHE=ready
else
  "$php" artisan view:clear >/dev/null
  echo VIEW_CACHE=skipped
fi
if "$php" artisan route:cache >/dev/null 2>&1; then
  echo ROUTE_CACHE=ready
else
  "$php" artisan route:clear >/dev/null
  echo ROUTE_CACHE=skipped
fi
echo CACHE=rebuilt
"$php" artisan up >/dev/null
phase=SMOKE
smoke() {
  local endpoint key code file attempt
  for endpoint in category store client/offers; do
    key="${endpoint//\//_}"
    file="$(mktemp "$backups/smoke-$id-XXXXXXXX")"
    for attempt in 1 2 3; do
      code="$(curl -sS --max-time 20 -o "$file" -w '%{http_code}' "https://backend.shopround.net/api/$endpoint?__deploy=$id-$attempt" -H 'Accept: application/json' -H 'Cache-Control: no-cache, no-store' 2>/dev/null)" || code=000
      echo "HTTP_${key}=$code"
      if [[ "$code" == 200 ]] && "$php" -r '$r=json_decode(file_get_contents($argv[1]),true); if(!is_array($r)||($r["status"]??null)!==true||!array_key_exists("data",$r)) exit(1); if($argv[2]==="client/offers"){if(!is_array($r["data"]))exit(1);foreach($r["data"] as $o){if(!is_array($o)||!array_key_exists("buy_quantity",$o)||!array_key_exists("free_quantity",$o)||($o["status"]??null)!=="active")exit(1);}}' "$file" "$endpoint"; then
        echo "CONTRACT_${key}=passed"
        break
      fi
      if [[ "$attempt" == 3 ]]; then
        echo "CONTRACT_${key}=failed"
        rm -f -- "$file"
        return 1
      fi
      sleep 2
    done
    rm -f -- "$file"
  done
}
if ! smoke; then
  # If PHP workers retained a route/config cache, try uncached Laravel once.
  "$php" artisan route:clear >/dev/null
  "$php" artisan config:clear >/dev/null
  echo CACHE=uncached_retry
  smoke || { echo SMOKE=failed; exit 1; }
fi
echo SMOKE=passed
printf '%s\n' "$target" > "$backups/deployed-sha"
rm -f -- "$helper" "$archive"
success=1
rm -rf -- "$stage"
echo DEPLOY=success
