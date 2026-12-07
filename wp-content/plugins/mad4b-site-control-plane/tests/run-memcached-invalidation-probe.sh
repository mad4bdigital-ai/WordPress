#!/bin/bash
# Disposable backend acceptance; no live WordPress or data.
mode=${1:-protocol}
case "$mode" in protocol|native) ;; *) exit 2;; esac
set -euo pipefail
p=$(cd "$(dirname "$0")/.." && pwd)
lab=$(mktemp -d /tmp/mad4b-memcached-probe.XXXXXX)
name="mad4b-memcached-probe-$(basename "$lab" | cut -d. -f2)"
started=0
cleanup(){ if [ "$started" = 1 ]; then docker stop "$name" >/dev/null; fi; rm -rf -- "$lab"; }
trap cleanup EXIT
chmod 755 "$lab"
mkdir "$lab/socket"
chmod 1777 "$lab/socket"
cp "$p/includes/class-mad4b-scp-object-cache-diagnostics.php" "$lab/diagnostics.php"
if [ "$mode" = native ]; then
  cp "$p/tests/fixtures/memcached-native-invalidation-probe.php" "$lab/run.php"
else
  cp "$p/tests/fixtures/memcached-invalidation-probe.php" "$lab/run.php"
fi
memcached_image='memcached@sha256:084fb554292d1447bc2c68b80c2331b98834514f56c866bc21a61be3c2ee376d'
php_image='php@sha256:50956f094e90a716d43bea28087d447555ad80510e386ab8c9c10d8c70d781a9'
if [ "$mode" = native ]; then
  php_image=$(docker image inspect mad4b-fixture-php85-memcached:3.4.0 --format '{{.Id}}')
fi
docker run -d --rm --pull=never --name "$name" --network none --cap-drop ALL --memory 96m -v "$lab/socket":/socket "$memcached_image" memcached -m 16 -s /socket/memcached.sock -a 777 -U 0 >/dev/null
started=1
for i in $(seq 1 30); do if [ -S "$lab/socket/memcached.sock" ]; then break; fi; sleep .2; done
test -S "$lab/socket/memcached.sock"
probe(){ docker run --rm --pull=never --network none --read-only --cap-drop ALL -v "$lab":/fixture:ro --entrypoint php "$php_image" /fixture/run.php "$@"; }
seed=$(probe invalidation-seed)
token=$(printf '%s' "$seed" | python3 -c 'import json,sys; r=json.load(sys.stdin); assert r["seeded"] and not r["execution_ready"]; print(r["token"])')
check(){ python3 -c 'import json,sys; r=json.load(sys.stdin); assert r[sys.argv[1]] is True and r["control_present"] is True and r["provider_receipt_verified"] is False and r["execution_ready"] is False' "$1"; }
probe invalidation-delete "$token" | check target_delete_reported
probe invalidation-verify "$token" | check target_absence_observed
mv "$lab/socket/memcached.sock" "$lab/socket/offline.sock"
if result=$(probe invalidation-verify "$token"); then echo 'FAIL outage accepted'; exit 1; fi
printf '%s' "$result" | python3 -c 'import json,sys; assert json.load(sys.stdin)["code"]=="mad4b_cache_probe_control_unconfirmed"'
mv "$lab/socket/offline.sock" "$lab/socket/memcached.sock"
probe invalidation-verify "$token" | check target_absence_observed
echo "PASS Memcached process-separated targeted invalidation, outage rejection and recovery ($mode fixture only)"
