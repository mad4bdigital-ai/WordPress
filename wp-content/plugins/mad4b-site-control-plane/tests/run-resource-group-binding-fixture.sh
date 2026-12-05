#!/bin/bash
# Isolated real-engine acceptance. No live config, data, services or network.
set -eu
test "$#" -ge 1 && test "$#" -le 2 || { echo "Usage: $0 /path/to/wordpress-core [redis|memcached]"; exit 2; }
backend=${2:-none}
case "$backend" in none|redis|memcached) ;; *) exit 2;; esac
php_image=sha256:d72350f363109341f20d31e074b262f3b8a6cb3a8d165239f05efc64438319f8
if [ "$backend" = memcached ]; then php_image=mad4b-fixture-php85-memcached-mysqli:3.4.0; fi
s=$(realpath "$1")
p=$(cd "$(dirname "$0")/.." && pwd)
# Qualify the actual provider before booting a database or shared cache.
# Do not convert a different vendor version into an accepted miss contract.
if [ "$backend" != none ]; then
  vendor="$s/wp-content/plugins/litespeed-cache"
  python3 - "$vendor" <<'PYQUAL'
import re,sys
from pathlib import Path
v=Path(sys.argv[1])
dropin=v/'lib/object-cache.php'
native=v/'src/object-cache.cls.php'
if not dropin.is_file() or not native.is_file():
    sys.exit("CACHE_PROVIDER_SOURCE_MISSING")
source=native.read_text()
missing=[method for method in ('usable','can_read','last_get_missed','is_non_persistent')
         if not re.search(r'function\s+'+method+r'\s*\(',source,re.I)]
config_ok='.litespeed_conf.php' in dropin.read_text()
if missing or not config_ok:
    sys.exit("CACHE_PROVIDER_CONTRACT_UNQUALIFIED missing_methods="+",".join(missing)
             +" fixture_config_compatible="+str(config_ok).lower())
PYQUAL
  docker image inspect "$php_image" >/dev/null 2>&1 || { echo "CACHE_FIXTURE_PHP_IMAGE_MISSING: $php_image" >&2; exit 2; }
fi

t=$(mktemp -d /tmp/mad4b-je-fixture.XXXXXX)
name="mad4b-je-fixture-$(basename "$t" | cut -d. -f2)"
started=0
cache_started=0
cache_name="$name-cache"
cleanup() { if [ "$cache_started" = 1 ]; then docker rm -f "$cache_name" >/dev/null 2>&1 || true; fi; if [ "$started" = 1 ]; then docker rm -f "$name" >/dev/null 2>&1 || true; fi; rm -rf -- "$t"; }
trap cleanup EXIT
chmod 755 "$t"
mkdir "$t/socket" "$t/wp" "$t/package"
# Preserve the original checkout; mount a disposable, readable fixture package.
cp -R "$p/includes" "$p/config" "$p/tests" "$t/package/"
chmod -R a+rX "$t/package"
chmod 1777 "$t/socket"
mkdir "$t/wp/wp-content" "$t/wp/wp-content/themes" "$t/wp/wp-content/plugins"
mkdir -p "$t/wp/wp-content/uploads/wc-logs"
# Minimal isolated entrypoint for native filesystem introspection.
printf '<?php // Disposable fixture only.\n' > "$t/wp/index.php"
cp -r "$s/wp-admin" "$s/wp-includes" "$t/wp/"
cp "$s/wp-settings.php" "$t/wp/"
cp -r "$s/wp-content/plugins/jet-engine" "$t/wp/wp-content/plugins/"
profile=${MAD4B_RESOURCE_FIXTURE_PROFILE:-mixed}
case "$profile" in
 mixed)
  for vendor in jetformbuilder woocommerce; do
   if [ -d "$s/wp-content/plugins/$vendor" ]; then cp -r "$s/wp-content/plugins/$vendor" "$t/wp/wp-content/plugins/"; fi
  done
  bash "$p/tests/prepare-resource-fixture-providers.sh" "$t/wp/wp-content/plugins"
  ;;
 jetengine-only) echo "RESOURCE_FIXTURE_PROFILE: explicit JetEngine-only";;
 *) echo "Unsupported resource fixture profile" >&2; exit 2;;
esac
cp "$p/tests/resource-group-binding-fixture.php" "$t/wp/test.php"
if [ -f "$p/../mad4b-cache-lifecycle/includes/runtime.php" ]; then
  cp "$p/../mad4b-cache-lifecycle/includes/runtime.php" "$t/wp/cache-lifecycle-runtime.php"
  cp "$p/../mad4b-cache-lifecycle/includes/generation-identity.php" "$t/wp/generation-identity.php"
  cp "$p/../mad4b-cache-lifecycle/includes/control.php" "$t/wp/cache-lifecycle-control.php"
fi
if [ "$backend" != none ]; then
  cp -r "$s/wp-content/plugins/litespeed-cache" "$t/wp/wp-content/plugins/"
  cp "$t/wp/wp-content/plugins/litespeed-cache/lib/object-cache.php" "$t/wp/wp-content/object-cache.php"
  cp "$p/tests/custom-writer-cache-child.php" "$t/wp/cache-child.php"
  python3 - "$t/wp/wp-content/.litespeed_conf.php" "$backend" <<'PYCONF'
import json,sys
from pathlib import Path
b=sys.argv[2]
config={"object":True,"object-kind":b=='redis',"object-host":"/fixture-socket/"+b+".sock","object-port":0,"object-persistent":False,"object-admin":True,"object-db_id":0,"object-global_groups":[],"object-non_persistent_groups":[],"object-life":120,"debug":False}
Path(sys.argv[1]).write_text("<?php exit; // LiteSpeed Cache runtime configuration. Do not edit. ?>\n"+json.dumps(config))
PYCONF
  if [ "$backend" = redis ]; then
    docker run -d --name "$cache_name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=32 --memory=96m --cpus=.25 --tmpfs /tmp:rw,nosuid,nodev,size=16m --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint redis-server sha256:7f7d30b7fdd09467bac58198a1f166dd69789d348d4fe859cccb20e0cf287fbe --port 0 --unixsocket /fixture-socket/redis.sock --unixsocketperm 777 --save "" --appendonly no --dir /tmp >/dev/null
  else
    docker run -d --name "$cache_name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=32 --memory=96m --cpus=.25 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint memcached 084fb554292d -s /fixture-socket/memcached.sock -a 0777 -p 0 -U 0 -m 16 -t 1 >/dev/null
  fi
  cache_started=1
  for i in $(seq 1 20); do if [ -S "$t/socket/$backend.sock" ]; then break; fi; sleep .2; done
  test -S "$t/socket/$backend.sock"
fi
chmod -R a+rX "$t/wp"
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint /bin/bash sha256:f16d7a344413e519dff518f27bdb221388f84b0d274c97c4fb5f2cb0dc1b34fa -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --skip-networking --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e 'CREATE DATABASE resource_fixture CHARACTER SET utf8mb4'
docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=256m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=32m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --mount type=bind,source="$t/package",target=/package,readonly --tmpfs /fixture-wp/wp-content/uploads:rw,nosuid,nodev,size=16m,mode=1777 --entrypoint php "$php_image" /fixture-wp/test.php
