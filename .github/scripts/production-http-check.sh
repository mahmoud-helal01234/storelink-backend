set -euo pipefail
umask 077
php="$1"
live="$HOME/backend.shopround.net"
failed="$HOME/shopround_backups/backend-failed-46489989514-1"
test -d "$failed"
for ep in category store client/offers; do
  key="$(printf '%s' "$ep" | tr '/' '_')"
  tmp="$(mktemp)"
  code="$(curl -sS --max-time 15 -o "$tmp" -w '%{http_code}' "https://backend.shopround.net/api/$ep" -H 'Accept: application/json' 2>/dev/null)" || code=000
  echo "LIVE_${key}_HTTP=$code"
  "$php" -r '$r=json_decode(file_get_contents($argv[1]),true); echo "LIVE_".$argv[2]."_JSON=".(is_array($r)?(($r["status"]??null)===true?"true":"other"):"invalid").PHP_EOL;' "$tmp" "$key"
  rm -f "$tmp"
done
echo "PERM_LIVE=$(stat -c %a "$live")"
echo "PERM_PUBLIC=$(stat -c %a "$failed/public")"
echo "PERM_INDEX=$(stat -c %a "$failed/public/index.php")"
# Run GETs against the privately retained failed release, without serving it.
# Bypass cached configuration, which contains absolute paths from the previous docroot.
cd "$failed"
for ep in category store client/offers; do
  key="$(printf '%s' "$ep" | tr '/' '_')"
  APP_CONFIG_CACHE="$failed/bootstrap/cache/diagnostic-nonexistent.php" APP_ROUTES_CACHE="$failed/bootstrap/cache/diagnostic-routes-nonexistent.php" "$php" -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);
$request=Illuminate\Http\Request::create("/api/".$argv[1],"GET",[],[],[],["HTTP_ACCEPT"=>"application/json","HTTP_HOST"=>"backend.shopround.net","HTTPS"=>"on"]);
try {
 $response=$kernel->handle($request);
 echo "STAGE_".$argv[2]."_HTTP=".$response->getStatusCode().PHP_EOL;
 $r=json_decode($response->getContent(),true);
 echo "STAGE_".$argv[2]."_JSON=".(is_array($r)?(($r["status"]??null)===true?"true":"other"):"invalid").PHP_EOL;
} catch(Throwable $e) {
 echo "STAGE_".$argv[2]."_ERROR=".str_replace("\\","_",(new ReflectionClass($e))->getName()).PHP_EOL;
}
' "$ep" "$key" 2>/dev/null || true
done
echo CHECK=complete
