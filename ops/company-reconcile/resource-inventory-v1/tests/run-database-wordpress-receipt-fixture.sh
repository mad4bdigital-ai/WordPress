#!/bin/bash
# Isolated real-engine acceptance. No live config, data, services or network.
set -eu
test "$#" = 1 || { echo "Usage: $0 /path/to/wordpress-core"; exit 2; }
s=$(realpath "$1")
p=$(cd "$(dirname "$0")" && pwd)
t=$(mktemp -d /tmp/mad4b-receipt-wp-fixture.XXXXXX)
name="mad4b-receipt-wp-fixture-$(basename "$t" | cut -d. -f2)"
started=0
redis_started=0
reader_started=0
reader_name="$name-reader"
redis_name="$name-redis"
cleanup() { if [ "$reader_started" = 1 ]; then docker rm -f "$reader_name" >/dev/null 2>&1 || true; fi; if [ "$redis_started" = 1 ]; then docker rm -f "$redis_name" >/dev/null 2>&1 || true; fi; if [ "$started" = 1 ]; then docker rm -f "$name" >/dev/null 2>&1 || true; fi; rm -rf -- "$t"; }
trap cleanup EXIT
chmod 755 "$t"
mkdir "$t/socket" "$t/wp" "$t/journal"
mkdir -m 700 "$t/journal/production" "$t/journal/staging"
chown 33:33 "$t/journal" "$t/journal/production" "$t/journal/staging"
chmod 700 "$t/journal" "$t/journal/production" "$t/journal/staging"
chmod 1777 "$t/socket"
mkdir "$t/wp/wp-content" "$t/wp/wp-content/themes" "$t/wp/wp-content/plugins"
cp -r "$s/wp-admin" "$s/wp-includes" "$t/wp/"
cp "$s/wp-settings.php" "$t/wp/"
cp "$p/database-wordpress-receipt-fixture.php" "$t/wp/test.php"
cp "$p/database-wordpress-receipt-storage-adapter.php" "$t/wp/storage-adapter.php"
cp "$p/fixture-native-transaction.php" "$t/wp/"
cp "$p/receipt-recovery-storage-fixture.php" "$t/wp/"
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-receipt-recovery-storage-transition.php" "$t/wp/recovery-storage-transition.php"
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-database-storage-transition.php" "$t/wp/storage-transition.php"
for dependency in database-topology database-transaction-guard database-failure-semantics entropy; do
 cp "$p/../../../../wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-scp-$dependency.php" "$t/wp/"
done
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/compat/306-mad4b-central-vps-broker.php" "$t/wp/broker.php"
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/compat/305-mad4b-central-ssh-command-intake.php" "$t/wp/intake.php"
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-database-receipt-readback.php" "$t/wp/receipt-readback.php"
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-option-storage-readback.php" "$t/wp/"
for component in option-storage-preflight receipt-recovery-readback receipt-only-finalizer dedicated-session-review database-endpoint-resolver option-trigger-review locked-storage-review atomic-option-mechanics atomic-transaction-lifecycle recovery-governance-review recovery-append-plan receipt-recovery-storage-transition recovery-commit-review receipt-cache-reconciliation recovery-journal recovery-coordinator linked-authority-review dependency-summary provider-runtime-review; do
 cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-$component.php" "$t/wp/"
done
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/diagnostics/313-mad4b-broker-remote-ssh-diagnostic.php" "$t/wp/broker-diagnostic.php"
cp "$p/../../../../wp-content/plugins/mad4b-site-control-plane/tests/fixtures/redis-object-cache.php" "$t/wp/wp-content/object-cache.php"
# Adapt only the disposable copy to a Unix socket.
sed -i 's/\$this->redis->connect( \$host, \$port, 2.0 )/$this->redis->connect( "\/fixture-socket\/redis.sock", 0, 2.0 )/' "$t/wp/wp-content/object-cache.php"
chmod -R a+rX "$t/wp"
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint /bin/bash sha256:f16d7a344413e519dff518f27bdb221388f84b0d274c97c4fb5f2cb0dc1b34fa -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --bind-address=127.0.0.1 --port=3307 --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e 'CREATE DATABASE resource_fixture CHARACTER SET utf8mb4'
docker run -d --name "$redis_name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --memory=96m --cpus=.25 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint redis-server sha256:7f7d30b7fdd09467bac58198a1f166dd69789d348d4fe859cccb20e0cf287fbe --port 0 --unixsocket /fixture-socket/redis.sock --unixsocketperm 777 --save '' --appendonly no >/dev/null
redis_started=1
for i in $(seq 1 30); do if test -S "$t/socket/redis.sock"; then break;fi;sleep .2;done
test -S "$t/socket/redis.sock"
run_phase(){
 local phase=$1; shift
 local network=none
 if [ "$phase" = tcp_readback ]; then network="container:$name"; fi
 docker run --rm --pull=never --network="$network" --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=256m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=32m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --mount type=bind,source="$t/journal",target=/fixture-journal "$@" --entrypoint php sha256:d72350f363109341f20d31e074b262f3b8a6cb3a8d165239f05efc64438319f8 /fixture-wp/test.php "$phase" > "$t/$phase.log"
 cat "$t/$phase.log"
 grep -Fxq "PHASE_COMPLETE=$phase" "$t/$phase.log"
}
wait_ready(){
 local phase=$1 marker=$2
 for i in $(seq 1 100); do
  if grep -Fxq "GATE_READY=$marker" "$t/$phase.log" 2>/dev/null;then return 0;fi
  sleep .1
 done
 return 1
}
run_phase seed
reader_started=1
run_phase stale_reader --name "$reader_name" &
reader_pid=$!
wait_ready stale_reader release_stale
run_phase commit
run_phase reconcile
touch "$t/socket/release_stale"
wait "$reader_pid"
reader_started=0
run_phase race_readback
run_phase repair
run_phase readback
grep -Fxq 'RESULT=ISOLATED_WP_PERSISTENT_CACHE_RECEIPT_VERIFIED' "$t/readback.log"
run_phase history_seed
run_phase history_commit
reader_started=1
run_phase history_holder --name "$reader_name" &
reader_pid=$!
wait_ready history_holder history_holder_locked
run_phase history_contender
wait "$reader_pid"
reader_started=0
run_phase history_readback
run_phase tcp_readback
grep -Fxq 'RESULT=ISOLATED_HISTORICAL_RECEIPT_STORAGE_VERIFIED' "$t/history_readback.log"
reader_started=1
run_phase outage_reader --name "$reader_name" &
reader_pid=$!
wait_ready outage_reader release_outage
docker stop "$redis_name" >/dev/null
redis_started=0
touch "$t/socket/release_outage"
wait "$reader_pid"
reader_started=0
echo 'RESULT=ISOLATED_RECEIPT_CACHE_RACE_AND_OUTAGE_VERIFIED'
