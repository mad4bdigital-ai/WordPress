#!/bin/bash
# Isolated real-engine acceptance. No live config, data, services or network.
set -eu
test "$#" = 1 || { echo "Usage: $0 /path/to/wordpress-core"; exit 2; }
# CI may build the same isolated runtime from a reviewed Dockerfile.
# The launcher validates image identity, never accepts mutable tags directly.
mariadb_image=${MAD4B_JE_MARIADB_IMAGE_ID:-sha256:f16d7a344413e519dff518f27bdb221388f84b0d274c97c4fb5f2cb0dc1b34fa}
php_image=${MAD4B_JE_PHP_IMAGE_ID:-sha256:d72350f363109341f20d31e074b262f3b8a6cb3a8d165239f05efc64438319f8}
for image in "$mariadb_image" "$php_image"; do
  [[ "$image" =~ ^sha256:[a-f0-9]{64}$ ]] || { echo 'Untrusted image identity'; exit 2; }
  test "$(docker image inspect "$image" --format '{{.Id}}')" = "$image"
done
s=$(realpath "$1")
p=$(cd "$(dirname "$0")/.." && pwd)
t=$(mktemp -d /tmp/mad4b-je-fixture.XXXXXX)
name="mad4b-je-fixture-$(basename "$t" | cut -d. -f2)"
started=0
uploads_used=0
cleanup() {
  local original_rc=$? cleanup_rc=0
  trap - EXIT
  if [ "$started" = 1 ]; then docker rm -f "$name" >/dev/null 2>&1 || true; fi
  # Elementor creates nested CSS directories as UID 33. A non-root CI
  # runner cannot unlink their contents; clean only this disposable mount
  # as its original writer, without adding privileges or hiding failures.
  if [ "$uploads_used" = 1 ]; then
    docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=128m --cpus=.5 --mount type=bind,source="$t/uploads",target=/fixture-uploads --entrypoint /bin/sh "$php_image" -ec 'find /fixture-uploads -mindepth 1 -delete' || cleanup_rc=1
  fi
  rm -rf -- "$t" || cleanup_rc=1
  if [ "$original_rc" -ne 0 ]; then exit "$original_rc"; fi
  exit "$cleanup_rc"
}
trap cleanup EXIT
chmod 755 "$t"
mkdir "$t/socket" "$t/wp" "$t/package"
# Stage only the required repository includes; preserve checkout permissions.
# A root-owned 0700 checkout must still work with the unprivileged PHP UID.
cp -R "$p/includes" "$t/package/"
chmod -R a+rX "$t/package"
chmod 1777 "$t/socket"
mkdir "$t/wp/wp-content" "$t/wp/wp-content/themes" "$t/wp/wp-content/plugins"
cp -r "$s/wp-admin" "$s/wp-includes" "$t/wp/"
cp "$s/wp-settings.php" "$t/wp/"
repo=$(cd "$p/../../.." && pwd)
cp -R "$repo/wp-content/themes/twentytwentyfive" "$t/wp/wp-content/themes/"
mkdir -p "$t/wp/wp-content/uploads" "$t/uploads"
chmod 1777 "$t/uploads"
printf '<?php // Isolated fixture only.\n' > "$t/wp/index.php"
bash "$p/tests/prepare-resource-fixture-providers.sh" "$t/wp/wp-content/plugins" presentation
cp "$p/tests/native-presentation-provider-fixture.php" "$t/wp/test.php"
chmod -R a+rX "$t/wp"
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint /bin/bash "$mariadb_image" -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --skip-networking --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e 'CREATE DATABASE resource_fixture CHARACTER SET utf8mb4'
uploads_used=1
for phase in install activate verify generate readback mutate regenerate final; do
  docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=32m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --mount type=bind,source="$t/package",target=/package,readonly --mount type=bind,source="$t/uploads",target=/fixture-wp/wp-content/uploads --entrypoint php "$php_image" -d memory_limit=384M /fixture-wp/test.php "$phase"
done
