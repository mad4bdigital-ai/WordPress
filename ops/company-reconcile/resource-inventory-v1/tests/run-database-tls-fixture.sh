#!/bin/bash
# Disposable TLS peer test. No external network, live configuration or credentials.
set -eu
p=$(cd "$(dirname "$0")" && pwd)
t=$(mktemp -d /tmp/mad4b-tls-fixture.XXXXXX)
name="mad4b-tls-fixture-$(basename "$t" | cut -d. -f2)"
started=0
cleanup(){ if [ "$started" = 1 ]; then docker rm -f "$name" >/dev/null 2>&1 || true; fi; rm -rf -- "$t"; }
trap cleanup EXIT
chmod 755 "$t"
mkdir "$t/socket" "$t/pki" "$t/client"
chmod 1777 "$t/socket"
chmod 755 "$t/pki" "$t/client"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=Disposable Fixture CA' -keyout "$t/ca.key" -out "$t/pki/ca.pem" >/dev/null 2>&1
openssl req -newkey rsa:2048 -nodes -subj '/CN=127.0.0.1' -keyout "$t/pki/server.key" -out "$t/server.csr" >/dev/null 2>&1
printf 'subjectAltName=IP:127.0.0.1\nextendedKeyUsage=serverAuth\n' > "$t/server.ext"
openssl x509 -req -in "$t/server.csr" -CA "$t/pki/ca.pem" -CAkey "$t/ca.key" -CAcreateserial -days 1 -extfile "$t/server.ext" -out "$t/pki/server.pem" >/dev/null 2>&1
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=Different Fixture CA' -keyout "$t/other.key" -out "$t/client/other.pem" >/dev/null 2>&1
cp "$t/pki/ca.pem" "$t/client/ca.pem"
# Only the disposable database container receives the ephemeral server private key.
chmod 644 "$t/pki/"* "$t/client/"*.pem
cp "$p/database-tls-fixture.php" "$t/client/test.php"
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-database-tls-policy.php" "$t/client/class-mad4b-original313-database-tls-policy.php"
cp "$p/../../../../wp-content/plugins/mad4b-platform/modules/authority/dynamic313/class-mad4b-original313-database-tls-endpoint-review.php" "$t/client/"
chmod 644 "$t/client/test.php"
docker run -d --name "$name" --rm --pull=never --network=none --read-only --cap-drop=ALL --security-opt=no-new-privileges --user mysql --pids-limit=80 --memory=512m --cpus=.5 --tmpfs /tmp:rw,nosuid,nodev,size=350m,mode=1777 --mount type=bind,source="$t/socket",target=/fixture-socket --mount type=bind,source="$t/pki",target=/fixture-pki,readonly --entrypoint /bin/bash sha256:f16d7a344413e519dff518f27bdb221388f84b0d274c97c4fb5f2cb0dc1b34fa -euc 'mkdir /tmp/fixture; mariadb-install-db --datadir=/tmp/fixture --auth-root-authentication-method=normal --skip-test-db >/tmp/install.log 2>&1; exec mariadbd --datadir=/tmp/fixture --bind-address=0.0.0.0 --port=3307 --socket=/fixture-socket/db.sock --pid-file=/tmp/fixture.pid --innodb-buffer-pool-size=64M --innodb-log-file-size=32M --max-connections=4 --ssl-ca=/fixture-pki/ca.pem --ssl-cert=/fixture-pki/server.pem --ssl-key=/fixture-pki/server.key --require-secure-transport=ON --log-error=/tmp/server.log' >/dev/null
started=1
ready=0
for i in $(seq 1 30); do if docker exec "$name" mariadb-admin --no-defaults --socket=/fixture-socket/db.sock -uroot ping >/dev/null 2>&1; then ready=1;break;fi;sleep .5;done
test "$ready" = 1
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot -e "CREATE DATABASE resource_fixture; CREATE USER 'fixture_reader'@'%' IDENTIFIED BY 'fixture-only' REQUIRE SSL; GRANT SELECT ON resource_fixture.* TO 'fixture_reader'@'%'"
docker exec "$name" mariadb --no-defaults --socket=/fixture-socket/db.sock -uroot --database=resource_fixture --batch --skip-column-names -e 'SELECT SHA2(CONCAT_WS(CHAR(31), DATABASE(), @@hostname, @@port, @@version),256)' > "$t/client/endpoint.txt"
chmod 644 "$t/client/endpoint.txt"
docker run --rm --pull=never --network="container:$name" --read-only --cap-drop=ALL --security-opt=no-new-privileges --user 33:33 --memory=128m --cpus=.5 --mount type=bind,source="$t/client",target=/fixture-client,readonly --entrypoint php sha256:d72350f363109341f20d31e074b262f3b8a6cb3a8d165239f05efc64438319f8 /fixture-client/test.php
