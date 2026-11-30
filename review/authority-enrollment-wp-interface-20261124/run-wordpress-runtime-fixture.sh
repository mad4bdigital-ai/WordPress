#!/bin/bash
# Isolated real-engine acceptance. No live config, data, services or network.
set -eu
test "$#" = 1 || test "$#" = 3 || { echo "Usage: $0 /path/to/wordpress-core [integration-repository exact-commit]"; exit 2; }
s=$(realpath "$1")
p=$(cd "$(dirname "$0")" && pwd)
t=$(mktemp -d /tmp/mad4b-lifecycle-fixture.XXXXXX)
name="mad4b-lifecycle-fixture-$(basename "$t" | cut -d. -f2)"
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
cp "$p/class-mad4b-authority-enrollment-read-interface.php" "$t/wp/interface.php"
if [ "$#" = 3 ]; then
  repo=$(realpath "$2")
  commit="$3"
  [[ "$commit" =~ ^[0-9a-f]{40}$ ]]
  test "$(git -C "$repo" rev-parse --verify "$commit^{commit}")" = "$commit"
  # Exercise the actual active provider at the same immutable revision.
  git -C "$repo" show "$commit:wp-content/plugins/mad4b-site-control-plane/includes/class-mad4b-authority-enrollment-read-interface.php" > "$t/wp/interface.php"
  cmp "$p/class-mad4b-authority-enrollment-read-interface.php" "$t/wp/interface.php"
  for f in class-mad4b-scp-canonicalization.php class-mad4b-scp-ability-contract-inspector.php class-mad4b-scp-capability-descriptor-registry.php class-mad4b-scp-server-registration-evidence.php class-mad4b-scp-server-core-catalog.php; do
    git -C "$repo" show "$commit:wp-content/plugins/mad4b-site-control-plane/includes/$f" > "$t/wp/$f"
  done
  printf 'DESCRIPTOR_SOURCE_COMMIT=%s\n' "$commit"
fi
chmod -R a+rX "$t/wp"
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint /bin/bash sha256:f16d7a344413e519dff518f27bdb221388f84b0d274c97c4fb5f2cb0dc1b34fa -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --skip-networking --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e 'CREATE DATABASE resource_fixture CHARACTER SET utf8mb4'
docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=256m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=32m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --entrypoint php sha256:d72350f363109341f20d31e074b262f3b8a6cb3a8d165239f05efc64438319f8 /fixture-wp/test.php
