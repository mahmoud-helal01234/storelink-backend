#!/usr/bin/env bash
set -euo pipefail
umask 077
export GIT_OPTIONAL_LOCKS=0
deploy="$(realpath -- "$1")"
expected="$(realpath -- "$HOME/backend.shopround.net")"
[[ "$deploy" == "$expected" && -f "$deploy/artisan" && -f "$deploy/.env" ]]
cd -- "$deploy"
if [[ "$(git rev-parse HEAD)" == "$2" ]]; then
  echo BASE_MATCH=yes
else
  echo BASE_MATCH=no
  exit 1
fi
backup_dir="$HOME/shopround_backups"
mkdir -p -- "$backup_dir"
chmod 700 -- "$backup_dir"
backup="$(mktemp "$backup_dir/backend_predeploy_XXXXXXXX.tar.gz")"
if ! tar -czf "$backup" -C "$HOME" backend.shopround.net || ! gzip -t "$backup"; then
  echo BACKUP=failed
  exit 1
fi
echo BACKUP=verified
printf 'BACKUP_BYTES=%s\n' "$(wc -c < "$backup" | tr -d '[:space:]')"
total=0; target=0; safe=0; local_only=0; conflict=0
while IFS=$'\t' read -r old new path; do
  [[ -n "$path" && "$path" != /* && "$path" != *../* ]]
  total=$((total+1))
  if [[ -L "$path" || ( -e "$path" && ! -f "$path" ) ]]; then
    conflict=$((conflict+1)); continue
  elif [[ -f "$path" ]]; then
    current="$(git hash-object --no-filters -- "$path")"
  else
    current="-"
  fi
  if [[ "$current" == "$new" ]]; then
    target=$((target+1))
  elif [[ "$current" == "$old" ]]; then
    safe=$((safe+1))
  elif [[ "$old" == "$new" ]]; then
    local_only=$((local_only+1))
  else
    conflict=$((conflict+1))
  fi
done < "$manifest"
untracked="$(git ls-files --others --exclude-standard -- app config routes database/migrations bootstrap resources public | grep -Ev '^public/(images/|storage/|\.well-known/)|^bootstrap/cache/' | wc -l)" || true
printf 'RUNTIME_FILES=%s\nALREADY_TARGET=%s\nSAFE_CHANGES=%s\nLOCAL_ONLY_CHANGES=%s\nCONFLICTS=%s\nUNTRACKED_RUNTIME=%s\n' "$total" "$target" "$safe" "$local_only" "$conflict" "$untracked"
if (( conflict > 0 || local_only > 0 || untracked > 0 )); then
  echo PLAN=blocked
else
  echo PLAN=review_required
fi
echo CHECK=complete
