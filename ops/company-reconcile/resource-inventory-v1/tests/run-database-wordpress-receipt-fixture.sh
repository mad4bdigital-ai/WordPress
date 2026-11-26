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
redis_name="$name-redis"
cleanup() { if [ "$redis_started" = 1 ]; then docker rm -f "$redis_name" >/dev/null 2>&1 || true; fi; if [ "$started" = 1 ]; then docker rm -f "$name" >/dev/null 2>&1 || true; fi; rm -rf -- "$t"; }
trap cleanup EXIT
chmod 755 "$t"
mkdir "$t/socket" "$t/wp"
chmod 1777 "$t/socket"
mkdir "$t/wp/wp-content" "$t/wp/wp-content/themes" "$t/wp/wp-content/plugins"
cp -r "$s/wp-admin" "$s/wp-includes" "$t/wp/"
cp "$s/wp-settings.php" "$t/wp/"
cp "$p/database-wordpress-receipt-fixture.php" "$t/wp/test.php"
cp "$p/../../../../wp-content/plugins/mad4b-site-control-plane/tests/fixtures/redis-object-cache.php" "$t/wp/wp-content/object-cache.php"
# Adapt only the disposable copy to a Unix socket.
sed -i 's/\$this->redis->connect( \$host, \$port, 2.0 )/$this->redis->connect( "\/fixture-socket\/redis.sock", 0, 2.0 )/' "$t/wp/wp-content/object-cache.php"
chmod -R a+rX "$t/wp"
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint /bin/bash sha256:f16d7a344413e519dff518f27bdb221388f84b0d274c97c4fb5f2cb0dc1b34fa -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --skip-networking --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e 'CREATE DATABASE resource_fixture CHARACTER SET utf8mb4'
docker run -d --name "$redis_name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --memory=96m --cpus=.25 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint redis-server sha256:7f7d30b7fdd09467bac58198a1f166dd69789d348d4fe859cccb20e0cf287fbe --port 0 --unixsocket /fixture-socket/redis.sock --unixsocketperm 777 --save '' --appendonly no >/dev/null
redis_started=1
for i in $(seq 1 30); do if test -S "$t/socket/redis.sock"; then break;fi;sleep .2;done
test -S "$t/socket/redis.sock"
for phase in seed commit reconcile readback; do
docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=256m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=32m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --entrypoint php sha256:d72350f363109341f20d31e074b262f3b8a6cb3a8d165239f05efc64438319f8 /fixture-wp/test.php "$phase" > "$t/$phase.log"
cat "$t/$phase.log"
grep -Fxq "PHASE_COMPLETE=$phase" "$t/$phase.log"
done
grep -Fxq 'RESULT=ISOLATED_WP_PERSISTENT_CACHE_RECEIPT_VERIFIED' "$t/readback.log"
