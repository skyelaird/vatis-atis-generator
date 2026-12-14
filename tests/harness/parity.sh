#!/usr/bin/env bash
# End-to-end parity: for every preset of every station in a profile, run vATIS
# twice on the same METARs - once building the ATIS itself, once consuming this
# project's endpoints as its external generator - and compare.
#
#   tests/harness/parity.sh <profile.json> [metars.txt]
#
# Needs: the harness built (see README.md), PHP, python3. Starts a local PHP
# server on 127.0.0.1:8099 serving only the given profile.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"; repo="$(cd "$here/../.." && pwd)"
profile="$(realpath "$1")"; metars="$(realpath "${2:-$repo/tests/parity/metars.txt}")"
bin="$here/bin/Release/net10.0/linux-x64/Harness"
[ -x "$bin" ] || { echo "Build the harness first (see tests/harness/README.md)"; exit 2; }

work="$(mktemp -d)"; mkdir -p "$work/profiles"; cp "$profile" "$work/profiles/p.json"
cat > "$work/config.php" <<PHP
<?php return ['profiles_dir' => '$work/profiles', 'rsc' => 'none', 'online' => false, 'cache_dir' => '$work/cache'];
PHP
# The front controller reads config/config.php; point it at ours through a tiny router.
cat > "$work/router.php" <<PHP
<?php
require '$repo/src/bootstrap.php';
\$app = new AtisGenerator\App(require '$work/config.php');
[\$s, \$h, \$b] = \$app->handle('GET', parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH), array_map('strval', \$_GET));
http_response_code(\$s); foreach (\$h as \$k => \$v) header("\$k: \$v"); echo \$b;
PHP
php -S 127.0.0.1:8099 "$work/router.php" >"$work/server.log" 2>&1 & srv=$!
trap 'kill $srv 2>/dev/null; rm -rf "$work"' EXIT
sleep 1

fail=0; n=0
while IFS=$'\t' read -r icao preset; do
  n=$((n+1))
  "$bin" "$profile" "$icao" "$preset" K "$metars" > "$work/in.jsonl" 2>/dev/null
  EXT_BASE=http://127.0.0.1:8099 "$bin" "$profile" "$icao" "$preset" K "$metars" > "$work/ex.jsonl" 2>/dev/null
  printf '%-6s %-22s ' "$icao" "$preset"
  python3 "$here/compare.py" "$work/in.jsonl" "$work/ex.jsonl" | head -1 || true
  python3 "$here/compare.py" "$work/in.jsonl" "$work/ex.jsonl" >/dev/null || fail=$((fail+1))
done < <(python3 -c "
import json,sys
for s in json.load(open(sys.argv[1], encoding='utf-8'))['stations']:
    for p in s['presets']: print(s['identifier'] + '\t' + p['name'])" "$profile")
echo "$n presets, $fail with differences"
[ "$fail" -eq 0 ]
