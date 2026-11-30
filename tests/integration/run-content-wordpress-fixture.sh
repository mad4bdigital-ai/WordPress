#!/bin/bash
# Isolated real-engine acceptance. No live config, data, services or network. WordPress production-default runtime.
set -eu
test "$#" = 3 || { echo "Usage: $0 /path/to/wordpress-core /path/to/repo staging|production"; exit 2; }
case "$3" in staging|production) ;; *) echo "Invalid environment" >&2; exit 2;; esac
s=$(realpath "$1")
p=$(cd "$(dirname "$0")" && pwd)
t=$(mktemp -d /tmp/mad4b-content-integration-fixture.XXXXXX)
name="mad4b-content-integration-fixture-$(basename "$t" | cut -d. -f2)"
started=0
cleanup() { if [ "$started" = 1 ]; then docker rm -f "$name" >/dev/null 2>&1 || true; fi; rm -rf -- "$t"; }
trap cleanup EXIT
chmod 755 "$t"
mkdir "$t/socket" "$t/wp"
chmod 1777 "$t/socket"
mkdir "$t/wp/wp-content" "$t/wp/wp-content/themes" "$t/wp/wp-content/plugins"
cp -r "$s/wp-admin" "$s/wp-includes" "$t/wp/"
cp "$s/wp-settings.php" "$t/wp/"
cp "$p/wordpress-runtime-fixture.php" "$t/wp/test.php"
if [ "$3" = staging ]; then sed -i "s/define('WP_INSTALLING',true);/define('WP_ENVIRONMENT_TYPE','staging'); define('WP_INSTALLING',true);/" "$t/wp/test.php"; fi
git -C "$2" archive HEAD wp-content/plugins/mad4b-site-control-plane wp-content/plugins/mad4b-company-portfolio-manager wp-content/plugins/mad4b-content-creation-control | tar -x -C "$t/wp"

chmod -R a+rX "$t/wp"
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint /bin/bash sha256:f16d7a344413e519dff518f27bdb221388f84b0d274c97c4fb5f2cb0dc1b34fa -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --skip-networking --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e 'CREATE DATABASE resource_fixture CHARACTER SET utf8mb4'
docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=256m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=32m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --entrypoint php sha256:d72350f363109341f20d31e074b262f3b8a6cb3a8d165239f05efc64438319f8 /fixture-wp/test.php
