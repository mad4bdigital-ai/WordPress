#!/bin/bash
# Isolated real-engine acceptance. No live config, data, services or network.
set -eu
test "$#" -ge 1 && test "$#" -le 2 || { echo "Usage: $0 /path/to/wordpress-core [ci|litespeed|typed-meta|route-delivery|atomic-route|owned-evidence|native-absence|native-absence-unqualified|native-generation-race|memcached-generation-race|memcached-storage-parity|memcached-option-writer|memcached-option-reader|core-cas|redis-cas-hold|memcached-cas-hold]"; exit 2; }
provider=${2:-ci}
case "$provider" in ci|litespeed|typed-meta|route-delivery|atomic-route|owned-evidence|native-absence|native-absence-unqualified|native-generation-race|memcached-generation-race|memcached-storage-parity|memcached-option-writer|memcached-option-reader|core-cas|redis-cas-hold|memcached-cas-hold) ;; *) exit 2;; esac
php_image=sha256:d72350f363109341f20d31e074b262f3b8a6cb3a8d165239f05efc64438319f8
if [ "$provider" = memcached-generation-race ] || [ "$provider" = memcached-storage-parity ] || [ "$provider" = memcached-cas-hold ] || [ "$provider" = memcached-option-writer ] || [ "$provider" = memcached-option-reader ]; then
  php_image=${MAD4B_FIXTURE_MEMCACHED_PHP_IMAGE_ID:?Immutable Memcached PHP fixture image ID required}
  [[ "$php_image" =~ ^sha256:[a-f0-9]{64}$ ]]
  test "$(docker image inspect "$php_image" --format '{{.Id}}')" = "$php_image"
fi
s=$(realpath "$1")
p=$(cd "$(dirname "$0")/.." && pwd)
t=$(mktemp -d /tmp/mad4b-je-fixture.XXXXXX)
name="mad4b-je-fixture-$(basename "$t" | cut -d. -f2)"
started=0
redis_started=0
redis_name="$name-redis"
cleanup() {
  local original_rc=$? cleanup_rc=0
  trap - EXIT
  if [ "$redis_started" = 1 ]; then docker rm -f "$redis_name" >/dev/null 2>&1 || true; fi
  if [ "$started" = 1 ]; then docker rm -f "$name" >/dev/null 2>&1 || true; fi
  if [ -d "$t/epoch/owned" ]; then
    docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=128m --cpus=.5 --mount type=bind,source="$t/epoch",target=/fixture-epoch --entrypoint /bin/sh "$php_image" -ec 'find /fixture-epoch/owned -mindepth 1 -delete; rmdir /fixture-epoch/owned' || cleanup_rc=1
  fi
  rm -rf -- "$t" || cleanup_rc=1
  if [ "$original_rc" -ne 0 ]; then exit "$original_rc"; fi
  exit "$cleanup_rc"
}
trap cleanup EXIT
chmod 755 "$t"
mkdir "$t/socket" "$t/wp" "$t/package"
# Stage fixture dependencies without changing the private source checkout.
cp -R "$p/includes" "$p/tests" "$p/config" "$t/package/"
chmod -R a+rX "$t/package"
chmod 1777 "$t/socket"
epoch_mount=()
if [ "$provider" = memcached-option-writer ]; then
  mkdir "$t/epoch"
  chmod 1777 "$t/epoch"
  epoch_mount=(--mount type=bind,source="$t/epoch",target=/fixture-epoch)
fi
mkdir "$t/wp/wp-content" "$t/wp/wp-content/themes" "$t/wp/wp-content/plugins"
cp -r "$s/wp-admin" "$s/wp-includes" "$t/wp/"
cp "$s/wp-settings.php" "$t/wp/"
if [ "$provider" = core-cas ] || [ "$provider" = redis-cas-hold ] || [ "$provider" = memcached-cas-hold ]; then
  cp "$p/tests/core-cas-process-fixture.php" "$t/wp/test.php"
  cp -r "$p/../mad4b-cache-lifecycle" "$t/wp/wp-content/plugins/"
  cp "$p/../../plugins/mad4b-site-control-plane/includes/mad4b-company-executor-time-cas-v1.php" "$t/wp/cas.php"
  cp "$p/../../plugins/mad4b-platform/modules/content/mad4b-company-exact-resource-evidence-v1.php" "$t/wp/evidence.php"
  cp "$p/../../mu-plugins/mad4b-company-executor-time-cas-policy-v1.json" "$t/wp/"
elif [ "$provider" = memcached-storage-parity ] || [ "$provider" = memcached-option-writer ] || [ "$provider" = memcached-option-reader ]; then
  cp "$p/tests/memcached-storage-parity-fixture.php" "$t/wp/test.php"
  cp -r "$p/../mad4b-cache-lifecycle" "$t/wp/wp-content/plugins/"
elif [ "$provider" = typed-meta ]; then
  cp "$p/tests/typed-meta-redis-process-fixture.php" "$t/wp/test.php"
elif [ "$provider" = native-generation-race ] || [ "$provider" = memcached-generation-race ]; then
  cp "$p/tests/native-cache-generation-race-fixture.php" "$t/wp/test.php"
  cp -r "$p/../mad4b-cache-lifecycle" "$t/wp/wp-content/plugins/"
elif [ "$provider" = native-absence ] || [ "$provider" = native-absence-unqualified ]; then
  cp "$p/tests/native-cache-absence-redis-process-fixture.php" "$t/wp/test.php"
  cp -r "$p/../mad4b-cache-lifecycle" "$t/wp/wp-content/plugins/"
elif [ "$provider" = owned-evidence ]; then
  cp "$p/tests/owned-evidence-redis-process-fixture.php" "$t/wp/test.php"
  if [ -d "$s/wp-content/plugins/jet-engine" ]; then cp -r "$s/wp-content/plugins/jet-engine" "$t/wp/wp-content/plugins/"; fi
  cp "$p/../../plugins/mad4b-platform/modules/content/mad4b-company-exact-resource-evidence-v1.php" "$t/wp/evidence.php"
  cp "$p/../../plugins/mad4b-site-control-plane/includes/mad4b-company-executor-time-cas-v1.php" "$t/wp/cas.php"
elif [ "$provider" = route-delivery ] || [ "$provider" = atomic-route ]; then
  if [ "$provider" = atomic-route ]; then
    cp "$p/tests/atomic-route-redis-process-fixture.php" "$t/wp/test.php"
  else
    cp "$p/tests/route-delivery-redis-process-fixture.php" "$t/wp/test.php"
  fi
  cp -r "$p/../mad4b-cache-lifecycle" "$t/wp/wp-content/plugins/"
else
  for plugin in jet-engine; do cp -r "$s/wp-content/plugins/$plugin" "$t/wp/wp-content/plugins/"; done
  cp "$p/tests/query-cache-redis-process-fixture.php" "$t/wp/test.php"
fi
if [ "$provider" = core-cas ]; then
  : # Core-only object cache; no shared-cache qualification claim.
elif [ "$provider" = memcached-generation-race ] || [ "$provider" = memcached-storage-parity ] || [ "$provider" = memcached-cas-hold ] || [ "$provider" = memcached-option-writer ] || [ "$provider" = memcached-option-reader ]; then
  cp "$p/tests/fixtures/memcached-generation-object-cache.php" "$t/wp/wp-content/object-cache.php"
elif [ "$provider" != litespeed ] && [ "$provider" != native-absence ] && [ "$provider" != native-absence-unqualified ] && [ "$provider" != native-generation-race ]; then
# Derive a test-only socket adapter from the existing CI drop-in.
python3 - "$p/tests/fixtures/redis-object-cache.php" "$t/wp/wp-content/object-cache.php" "$provider" <<'PYDROP'
from pathlib import Path
import sys
s=Path(sys.argv[1]).read_text()
s=s.replace("if ( ! defined( 'ABSPATH' ) ) { exit; }", "if ( ! defined( 'ABSPATH' ) || ABSPATH !== '/fixture-wp/' || !defined('MAD4B_JE_ISOLATED_FIXTURE') || !MAD4B_JE_ISOLATED_FIXTURE ) { exit; }")
s=s.replace("$this->redis->connect( $host, $port, 2.0 )", "$this->redis->connect( '/fixture-socket/redis.sock', 0, 2.0 )")
s=s.replace("return 'options' === (string)$group;", "return str_starts_with((string)$group, 'fixture-ledger-');")
if sys.argv[3] == "typed-meta":
    s=s.replace("return str_starts_with((string)$group, 'fixture-ledger-');", "return 'post_meta' === (string)$group;")
if sys.argv[3] == "owned-evidence":
    s=s.replace("return str_starts_with((string)$group, 'fixture-ledger-');", "return in_array((string)$group,['options','post_meta'],true);")
if sys.argv[3] in ("atomic-route","redis-cas-hold"):
    s=s.replace("return str_starts_with((string)$group, 'fixture-ledger-');", "return in_array((string)$group,['options','post_meta'],true);")
if sys.argv[3] == "route-delivery":
    s=s.replace("return str_starts_with((string)$group, 'fixture-ledger-');", "return 'options' === (string)$group;")
Path(sys.argv[2]).write_text(s)
PYDROP
else
  # Use the original plugin and drop-in, with newly generated fixture configuration only.
  cp -r "$s/wp-content/plugins/litespeed-cache" "$t/wp/wp-content/plugins/"
  cp "$t/wp/wp-content/plugins/litespeed-cache/lib/object-cache.php" "$t/wp/wp-content/object-cache.php"
  if [ "$provider" = native-generation-race ]; then
    # Deliberately test-only provider seam. Never patch the source tree.
    python3 - "$t/wp/wp-content/plugins/litespeed-cache/src/object-cache-wp.cls.php" <<'PYGEN'
from pathlib import Path
import hashlib, sys
p=Path(sys.argv[1])
raw=p.read_bytes()
assert hashlib.sha256(raw).hexdigest() in {
 'f542d01f5845a57fd387747c0aa6451ade65b99fe673818fbf79c302b76c5d26',
 'ca76509a1b5f866402d4e1c5c5a7484423092a265eb58d93beb24cb31d0d950a',
 # Reviewed packaged 7.8.1 _key() implementation; experiment only.
 'e30e1fceaee05f06ba085fe65a1c32c6324448c621a3bbe892434bfbfc7b25bd'}
needle=b"private function _key( $key, $group = 'default' ) {"
assert raw.count(needle)==1
p.write_bytes(raw.replace(needle,needle+b"\n\t\tif ( defined( 'MAD4B_JE_ISOLATED_FIXTURE' ) && MAD4B_JE_ISOLATED_FIXTURE && ABSPATH === '/fixture-wp/' && function_exists( 'mad4b_fixture_bind_meta_key' ) ) { $key = mad4b_fixture_bind_meta_key( $key, $group ); }",1))
PYGEN
  fi
  python3 - "$t/wp/wp-content" <<'PYCONF'
from pathlib import Path
import json,sys
root=Path(sys.argv[1])
dropin=(root/"object-cache.php").read_text()
config={"object":True,"object-kind":True,"object-host":"/fixture-socket/redis.sock","object-port":0,"object-persistent":False,"object-admin":True,"object-db_id":0,"object-global_groups":[],"object-non_persistent_groups":[],"object-life":120,"object-user":"","object-pswd":"","debug":False}
# Select the actual packaged drop-in's configuration contract, not its version.
guarded=".litespeed_conf.php" in dropin
legacy=".litespeed_conf.dat" in dropin
if guarded and legacy:
    # The native dual-format drop-in selects the guarded configuration first.
    # Require its actual precedence and parser contract, not a version guess.
    import re
    native_root=(root/"plugins/litespeed-cache/src/root.cls.php").read_text()
    precedence=r"file_exists\(\s*WP_CONTENT_DIR\s*\.\s*'/\.litespeed_conf\.php'\s*\)\s*\?\s*WP_CONTENT_DIR\s*\.\s*'/\.litespeed_conf\.php'\s*:\s*WP_CONTENT_DIR\s*\.\s*'/\.litespeed_conf\.dat'"
    if not re.search(precedence,dropin) or not re.search(r"const\s+CONF_FILE\s*=\s*'\.litespeed_conf\.php'",native_root) or not re.search(r"const\s+CONF_FILE_LEGACY\s*=\s*'\.litespeed_conf\.dat'",native_root) or 'CONF_FILE_GUARD' not in native_root or 'parse_conf_file' not in native_root:
        raise SystemExit("Unrecognized dual-format LiteSpeed configuration contract")
elif not (guarded or legacy):
    raise SystemExit("Unrecognized LiteSpeed configuration contract")
name=".litespeed_conf.php" if guarded else ".litespeed_conf.dat"
prefix="<?php exit; // LiteSpeed Cache runtime configuration. Do not edit. ?>\n" if guarded else ""
(root/name).write_text(prefix+json.dumps(config))
PYCONF
fi
chmod -R a+rX "$t/wp"
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint /bin/bash sha256:f16d7a344413e519dff518f27bdb221388f84b0d274c97c4fb5f2cb0dc1b34fa -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --skip-networking --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e 'CREATE DATABASE resource_fixture CHARACTER SET utf8mb4'
if [ "$provider" = memcached-generation-race ] || [ "$provider" = memcached-storage-parity ] || [ "$provider" = memcached-cas-hold ] || [ "$provider" = memcached-option-writer ] || [ "$provider" = memcached-option-reader ]; then
  docker run -d --name "$redis_name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=32 --memory=96m --cpus=.25 --tmpfs /tmp:rw,nosuid,nodev,size=16m --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint memcached sha256:084fb554292d1447bc2c68b80c2331b98834514f56c866bc21a61be3c2ee376d -m 16 -s /fixture-socket/memcached.sock -a 777 -U 0 >/dev/null
  redis_started=1
  for i in $(seq 1 30); do if [ -S "$t/socket/memcached.sock" ]; then break; fi; sleep .2; done
  test -S "$t/socket/memcached.sock"
elif [ "$provider" != core-cas ]; then
docker run -d --name "$redis_name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=32 --memory=96m --cpus=.25 --tmpfs /tmp:rw,nosuid,nodev,size=16m --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint redis-server sha256:7f7d30b7fdd09467bac58198a1f166dd69789d348d4fe859cccb20e0cf287fbe --port 0 --unixsocket /fixture-socket/redis.sock --unixsocketperm 777 --save "" --appendonly no --dir /tmp >/dev/null
redis_started=1
for i in $(seq 1 20); do if docker exec "$redis_name" redis-cli -s /fixture-socket/redis.sock ping | grep -qx PONG; then break;fi;sleep .2;done
test -S "$t/socket/redis.sock"
fi
phases="seed warm change verify"
if [ "$provider" = memcached-storage-parity ]; then phases="seed warm native-write native-verify sql-write stale-verify evict verify restore final term-gen-seed term-gen-rollback term-gen-commit term-gen-observe option-gen-seed option-gen-rollback option-gen-commit option-gen-observe option-outbox-seed option-outbox-rollback option-outbox-commit option-outbox-observe option-outbox-outage option-outbox-recover option-outbox-verify option-outbox-supersede option-outbox-reject"; fi
if [ "$provider" = memcached-option-writer ]; then phases="seed term-gen-seed option-gen-seed option-writer-seed option-writer-add option-writer-update option-writer-rollback option-writer-autoload option-writer-delete option-writer-verify"; fi
if [ "$provider" = memcached-option-reader ]; then phases="seed option-race-native-seed option-race-overlap option-race-observe option-race-native-api"; fi
if [ "$provider" = core-cas ]; then phases="seed reject commit observe"; fi
if [ "$provider" = redis-cas-hold ] || [ "$provider" = memcached-cas-hold ]; then phases="seed shared-hold shared-observe"; fi
if [ "$provider" = typed-meta ]; then phases="seed warm change stale deliver verify rollback rollback-verify"; fi
if [ "$provider" = route-delivery ]; then phases="seed warm enqueue first-recover verify uncertain uncertain-verify newer final"; fi
if [ "$provider" = atomic-route ]; then phases="seed fault-content fault-ledger fault-head commit observe supersede deliver confirm fault-existing-head fault-owner inverse inverse-confirm"; fi
if [ "$provider" = owned-evidence ]; then phases="seed warm filter-parity lock-closure inspect-rollback verify inspect-commit verify-commit reconcile-postimage"; fi
if [ "$provider" = native-generation-race ] || [ "$provider" = memcached-generation-race ]; then phases="seed legacy-race legacy-observe fenced-race fenced-observe actual-seed actual-advance actual-api actual-old-write actual-observe actual-repair actual-final writer-closure writer-observe"; fi
if [ "$provider" = native-absence ] || [ "$provider" = native-absence-unqualified ]; then phases="seed warm absent outage recover"; fi
if [ "$provider" = litespeed ]; then phases="$phases outage recover recovered-warm replay-verify delivery-outage delivery-apply delivery-confirm delivery-warm"; fi
for phase in $phases; do
  if [ "$phase" = option-outbox-outage ]; then
    mv "$t/socket/memcached.sock" "$t/socket/memcached.offline.sock"
  elif [ "$phase" = option-outbox-recover ]; then
    mv "$t/socket/memcached.offline.sock" "$t/socket/memcached.sock"
  elif [ "$phase" = outage ] || [ "$phase" = delivery-outage ]; then
    # Hide only the disposable socket; keep Redis and old cached entries alive.
    mv "$t/socket/redis.sock" "$t/socket/redis.offline.sock"
  elif [ "$phase" = recover ] || [ "$phase" = delivery-apply ]; then
    mv "$t/socket/redis.offline.sock" "$t/socket/redis.sock"
    docker exec "$redis_name" redis-cli -s /fixture-socket/redis.sock ping | grep -qx PONG
  fi
docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=256m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=32m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --mount type=bind,source="$t/package",target=/package,readonly "${epoch_mount[@]}" --entrypoint php "$php_image" -d log_errors=1 -d error_log=/dev/stderr /fixture-wp/test.php "$phase" "$provider"
done
