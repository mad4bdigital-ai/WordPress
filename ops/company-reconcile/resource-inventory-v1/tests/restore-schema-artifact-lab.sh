#!/bin/bash
# Isolated schema-only restore test. SQL is supplied only to the disposable DB.
set -euo pipefail
[[ -f /.dockerenv && "$(findmnt -n -o FSTYPE --target /var/lib/mysql)" == tmpfs && -z "$(ls -A /var/lib/mysql)" ]] || exit 1
sock=/tmp/mad4b-schema-restore.sock
mariadb-install-db --user=mysql --datadir=/var/lib/mysql --skip-test-db --auth-root-authentication-method=normal </dev/null >/tmp/init.log 2>&1
mariadbd --user=mysql --datadir=/var/lib/mysql --skip-networking --socket="$sock" --pid-file=/tmp/schema-restore.pid --innodb-buffer-pool-size=32M </dev/null >/tmp/server.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true' EXIT
ready=false
for i in $(seq 1 40);do
 if mariadb-admin --no-defaults --socket="$sock" -uroot ping >/dev/null 2>&1;then ready=true;break;fi
 sleep 0.25
done
[[ "$ready" == true ]]
q(){ mariadb --no-defaults --socket="$sock" -uroot --batch --skip-column-names "$@"; }
q -e 'CREATE DATABASE fixture_restore;'
q fixture_restore
names=$(q fixture_restore -e 'SHOW TABLES;' | LC_ALL=C sort)
mapfile -t tables <<< "$names"
count=0
for table in "${tables[@]}";do
    [[ "$table" =~ ^[A-Za-z0-9_]{1,64}$ ]]
    [[ "$(q fixture_restore -e "SELECT COUNT(*) FROM $table")" == 0 ]]
    count=$((count+1))
done
[[ "$count" -ge 1 && "$count" -le 32 ]]
if [[ "$#" -gt 0 ]];then
    [[ "$#" == "$count" ]]
    for table in "$@";do [[ "$table" =~ ^[A-Za-z0-9_]{1,64}$ ]];done
    [[ "$(printf '%s\n' "$@" | LC_ALL=C sort)" == "$(printf '%s\n' "${tables[@]}")" ]]
else
    [[ "$count" == 1 ]]
fi
echo "RESTORED_TABLE_COUNT=$count"
echo 'RESTORED_ROW_COUNT=0'
redump=$(mariadb-dump --no-defaults --socket="$sock" -uroot --no-data --skip-triggers --skip-lock-tables --skip-add-locks --skip-add-drop-table --skip-comments fixture_restore "${tables[@]}" | sha256sum | cut -d' ' -f1)
echo "REDUMP_SHA256=$redump"
