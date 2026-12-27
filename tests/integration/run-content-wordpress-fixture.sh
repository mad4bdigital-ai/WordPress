#!/bin/bash
# Isolated real-engine acceptance. No live config, data, services or network. WordPress production-default runtime.
set -eu
test "$#" = 3 || test "$#" = 4 || { echo "Usage: $0 /path/to/wordpress-core /path/to/repo staging|production [portfolio]"; exit 2; }
scope=${4:-content}
case "$scope" in content|portfolio) ;; *) exit 2;; esac
case "$3" in staging|production) ;; *) echo "Invalid environment" >&2; exit 2;; esac
s=$(realpath "$1")
repo=$(realpath "$2")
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
if [ "$3" = staging ]; then sed -i "s/^define('WP_DEBUG',false);/define('WP_ENVIRONMENT_TYPE','staging'); define('WP_DEBUG',false);/" "$t/wp/test.php"; fi
if [ "$scope" = portfolio ]; then
    : "${MAD4B_PORTFOLIO_WOOCOMMERCE_ARCHIVE:?Exact WooCommerce fixture archive required}"
    : "${MAD4B_PORTFOLIO_WOOCOMMERCE_SHA256:?Exact WooCommerce fixture digest required}"
    [[ "$MAD4B_PORTFOLIO_WOOCOMMERCE_SHA256" =~ ^[a-f0-9]{64}$ ]] || exit 2
    test "$(sha256sum "$MAD4B_PORTFOLIO_WOOCOMMERCE_ARCHIVE" | cut -d' ' -f1)" = "$MAD4B_PORTFOLIO_WOOCOMMERCE_SHA256"
    cp "$s/wp-load.php" "$t/wp/"
    # The native Commerce email module consumes this shared MU source during
    # activation. Stage only that tracked dependency; do not boot the MU tree.
    mkdir -p "$t/wp/wp-content/mu-plugins/includes"
    git -C "$repo" show "HEAD:wp-content/mu-plugins/includes/mad4b-company-email-brand-v1.php" > "$t/wp/wp-content/mu-plugins/includes/mad4b-company-email-brand-v1.php"
    test -s "$t/wp/wp-content/mu-plugins/includes/mad4b-company-email-brand-v1.php"
    mapfile -t plugins < <(git -C "$repo" ls-tree -d --name-only HEAD:wp-content/plugins | grep '^mad4b-' | sed 's|^|wp-content/plugins/|')
    test "${#plugins[@]}" -gt 0
    git -C "$repo" archive HEAD "${plugins[@]}" | tar -x -C "$t/wp"
    materializer="$t/wp/wp-content/plugins/mad4b-site-control-plane/tests/materialize-packaged-plugin.py"
    for slug in jet-engine sitepress-multilingual-cms; do
        git -C "$repo" show "HEAD:wp-content/plugins/$slug.zip" > "$t/$slug.zip"
        entry="$slug.php"; if [ "$slug" = sitepress-multilingual-cms ]; then entry=sitepress.php; fi
        python3 "$materializer" --archive "$t/$slug.zip" --plugins-dir "$t/wp/wp-content/plugins" --slug "$slug" --entry-file "$entry"
    done
    python3 "$materializer" --archive "$MAD4B_PORTFOLIO_WOOCOMMERCE_ARCHIVE" --plugins-dir "$t/wp/wp-content/plugins" --slug woocommerce
else
    git -C "$2" archive HEAD wp-content/plugins/mad4b-site-control-plane wp-content/plugins/mad4b-company-portfolio-manager wp-content/plugins/mad4b-content-creation-control | tar -x -C "$t/wp"
fi

chmod -R a+rX "$t/wp"

# Reuse the two exact images actually materialized and recorded by this CI job.
# A once-pinned PHP image can disappear from the runner after the base image
# changes; never silently pull a different image or touch a remote database.
: "${MAD4B_JE_MARIADB_IMAGE_ID:?Missing certified CI MariaDB image identity}"
: "${MAD4B_JE_PHP_IMAGE_ID:?Missing certified CI PHP image identity}"
for image in "$MAD4B_JE_MARIADB_IMAGE_ID" "$MAD4B_JE_PHP_IMAGE_ID"; do
    if ! [[ "$image" =~ ^sha256:[a-f0-9]{64}$ ]]; then
        echo "Invalid exact Docker image identity: $image" >&2
        exit 2
    fi
    if ! docker image inspect "$image" >/dev/null 2>&1; then
        echo "Required preloaded CI image unavailable: $image" >&2
        exit 2
    fi
done
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --entrypoint /bin/bash "$MAD4B_JE_MARIADB_IMAGE_ID" -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --skip-networking --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e 'CREATE DATABASE resource_fixture CHARACTER SET utf8mb4'
if [ "$scope" = portfolio ]; then
    docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=80 --memory=768m --cpus=1 --tmpfs /tmp:rw,nosuid,nodev,size=64m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --entrypoint /bin/sh "$MAD4B_JE_PHP_IMAGE_ID" -ec 'php -d memory_limit=384M /fixture-wp/test.php portfolio-install; php -d memory_limit=384M /fixture-wp/test.php portfolio-activate; php -d memory_limit=384M /fixture-wp/test.php portfolio-fresh'
else
    docker run --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --pids-limit=40 --memory=256m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=32m --mount type=bind,source="$t/socket",target=/fixture-socket,readonly --mount type=bind,source="$t/wp",target=/fixture-wp,readonly --entrypoint php "$MAD4B_JE_PHP_IMAGE_ID" /fixture-wp/test.php
fi
