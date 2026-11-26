#!/bin/bash
# Run only inside a disposable network-isolated MariaDB container.
set -euo pipefail
if [[ ! -f /.dockerenv || "$(findmnt -n -o FSTYPE --target /var/lib/mysql)" != tmpfs ]]; then
    echo 'DISPOSABLE_TMPFS_DATABASE_REQUIRED' >&2; exit 1
fi
if [[ -n "$(ls -A /var/lib/mysql)" ]]; then
    echo 'EMPTY_FIXTURE_DATA_DIRECTORY_REQUIRED' >&2; exit 1
fi
sock=/tmp/mad4b-recovery-lab.sock
mariadb-install-db --user=mysql --datadir=/var/lib/mysql --skip-test-db --auth-root-authentication-method=normal >/tmp/lab-init.log 2>&1
mariadbd --user=mysql --datadir=/var/lib/mysql --skip-networking --socket="$sock" --pid-file=/tmp/mad4b-recovery-lab.pid --innodb-buffer-pool-size=32M >/tmp/lab-server.log 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true' EXIT
ready=false
for i in $(seq 1 40); do
    if mariadb-admin --no-defaults --socket="$sock" -uroot ping >/dev/null 2>&1; then ready=true;break;fi
    sleep 0.25
done
[[ "$ready" == true ]] || { tail -20 /tmp/lab-server.log >&2;exit 1; }
q(){ mariadb --no-defaults --socket="$sock" -uroot --batch --skip-column-names "$@"; }
assert_eq(){ if [[ "$1" != "$2" ]]; then echo "FAILED $3" >&2;exit 1;fi;echo "PASS $3"; }
q <<'SQL'
CREATE DATABASE fixture_origin;
CREATE DATABASE fixture_restore;
CREATE TABLE fixture_origin.a_first (id INT PRIMARY KEY, amount INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE fixture_origin.z_last (id INT PRIMARY KEY, amount INT NOT NULL) ENGINE=InnoDB;
INSERT INTO fixture_origin.a_first VALUES (1,100);
INSERT INTO fixture_origin.z_last VALUES (1,100);
SQL
schema_digest(){
 mariadb-dump --no-defaults --socket="$sock" -uroot --no-data --skip-triggers --skip-lock-tables --skip-add-locks --skip-add-drop-table --skip-comments fixture_origin a_first z_last | sha256sum | cut -d' ' -f1
}
before=$(schema_digest)
mkfifo /tmp/lock.in /tmp/lock.out
q --unbuffered fixture_origin </tmp/lock.in >/tmp/lock.out &
locker=$!
exec 3>/tmp/lock.in
exec 4</tmp/lock.out
printf '%s\n' 'LOCK TABLES z_last WRITE;' "SELECT 'LOCKED';" >&3
read -r locked <&4
assert_eq "$locked" LOCKED FIXTURE_LOCK_ACQUIRED
mariadb-dump --no-defaults --socket="$sock" -uroot --single-transaction --quick --skip-lock-tables --skip-triggers --skip-comments fixture_origin a_first z_last >/tmp/fixture-dump.sql 2>/tmp/dump.log &
dump=$!
waiting=false
for i in $(seq 1 80);do
 if [[ "$(q -e "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND DB='fixture_origin' AND STATE LIKE '%metadata lock%' AND INFO LIKE '%z_last%';")" == 1 ]];then waiting=true;break;fi
 if ! kill -0 "$dump" 2>/dev/null;then break;fi
 sleep .1
done
if [[ "$waiting" != true ]];then
 printf '%s\n' 'UNLOCK TABLES;' >&3
 exec 3>&-;exec 4<&-;wait "$locker";wait "$dump" || true
 echo DUMP_WAIT_NOT_OBSERVED >&2;exit 1
fi
echo 'PASS DUMP_ACTIVE_WAITING_ON_SECOND_TABLE'
printf '%s\n' 'UPDATE z_last SET amount=200 WHERE id=1;' 'UNLOCK TABLES;' "SELECT 'COMMITTED';" >&3
read -r committed <&4
assert_eq "$committed" COMMITTED UPDATE_DURING_DUMP
exec 3>&-;exec 4<&-;wait "$locker";wait "$dump"
assert_eq "$(schema_digest)" "$before" STRUCTURE_STABLE_DURING_DUMP
q fixture_restore </tmp/fixture-dump.sql
assert_eq "$(q fixture_origin -e 'SELECT amount FROM z_last WHERE id=1')" 200 CURRENT_ROW_UPDATED
assert_eq "$(q fixture_restore -e 'SELECT amount FROM z_last WHERE id=1')" 100 DUMP_SNAPSHOT_EXCLUDES_CONCURRENT_UPDATE
assert_eq "$(q fixture_restore -e 'SELECT amount FROM a_first WHERE id=1')" 100 FIRST_TABLE_SNAPSHOT_MATCH
# A third table permits real DDL while the dump is blocked on the second.
q fixture_origin -e 'CREATE TABLE zz_ddl (id INT PRIMARY KEY) ENGINE=InnoDB; INSERT INTO zz_ddl VALUES (1);'
full_schema_digest(){
 mariadb-dump --no-defaults --socket="$sock" -uroot --no-data --skip-triggers --skip-lock-tables --skip-add-locks --skip-add-drop-table --skip-comments fixture_origin a_first z_last zz_ddl | sha256sum | cut -d' ' -f1
}
before_ddl=$(full_schema_digest)
mkfifo /tmp/ddl-lock.in /tmp/ddl-lock.out
q --unbuffered fixture_origin </tmp/ddl-lock.in >/tmp/ddl-lock.out &
locker=$!
exec 3>/tmp/ddl-lock.in
exec 4</tmp/ddl-lock.out
printf '%s\n' 'LOCK TABLES z_last WRITE;' "SELECT 'LOCKED';" >&3
read -r locked <&4
assert_eq "$locked" LOCKED DDL_FIXTURE_LOCK_ACQUIRED
mariadb-dump --no-defaults --socket="$sock" -uroot --single-transaction --quick --skip-lock-tables --skip-triggers --skip-comments fixture_origin a_first z_last zz_ddl >/tmp/fixture-ddl-dump.sql 2>/tmp/ddl-dump.log &
dump=$!
waiting=false
for i in $(seq 1 80);do
 if [[ "$(q -e "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND DB='fixture_origin' AND STATE LIKE '%metadata lock%' AND INFO LIKE '%z_last%';")" == 1 ]];then waiting=true;break;fi
 if ! kill -0 "$dump" 2>/dev/null;then break;fi
 sleep .1
done
if [[ "$waiting" != true ]];then
 printf '%s\n' 'UNLOCK TABLES;' >&3
 exec 3>&-;exec 4<&-;wait "$locker";wait "$dump" || true
 echo DDL_DUMP_WAIT_NOT_OBSERVED >&2;exit 1
fi
echo 'PASS DDL_DUMP_ACTIVE'
q fixture_origin -e 'SET SESSION lock_wait_timeout=3; ALTER TABLE zz_ddl ADD COLUMN changed_fixture INT NULL;'
kill -0 "$dump"
echo 'PASS DDL_COMMITTED_DURING_DUMP'
printf '%s\n' 'UNLOCK TABLES;' >&3
exec 3>&-;exec 4<&-;wait "$locker"
status=0;wait "$dump" || status=$?
after_ddl=$(full_schema_digest)
[[ "$before_ddl" != "$after_ddl" ]]
echo 'PASS DDL_STRUCTURAL_DRIFT_DETECTED'
echo "DDL_DUMP_EXIT_CODE=$status"
# A successful dump exit cannot override a changed structural preimage.
echo 'DDL_CAPTURE_REVIEW=REJECTED_STRUCTURAL_DRIFT'
echo "DUMP_SHA256=$(sha256sum /tmp/fixture-dump.sql | cut -d' ' -f1)"
echo 'RESULT=ISOLATED_DUMP_CONCURRENT_DML_AND_DDL_DRIFT_VERIFIED'
