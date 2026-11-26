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
CREATE DATABASE fixture_other;
CREATE TABLE fixture_origin.parent (id INT PRIMARY KEY, balance INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE fixture_origin.child (id INT PRIMARY KEY, parent_id INT NOT NULL, balance INT NOT NULL, FOREIGN KEY(parent_id) REFERENCES parent(id)) ENGINE=InnoDB;
CREATE TABLE fixture_other.unrelated (id INT PRIMARY KEY) ENGINE=InnoDB;
INSERT INTO fixture_origin.parent VALUES (1,100);
INSERT INTO fixture_origin.child VALUES (1,1,100);
SQL
mkfifo /tmp/fence.in /tmp/fence.out
q --unbuffered </tmp/fence.in >/tmp/fence.out &
fence=$!
exec 3>/tmp/fence.in
exec 4</tmp/fence.out
printf '%s\n' 'SET SESSION lock_wait_timeout=3;' 'BACKUP STAGE START;' 'BACKUP STAGE FLUSH;' 'BACKUP STAGE BLOCK_DDL;' "SELECT 'FENCE_ACTIVE';" >&3
read -r active <&4
assert_eq "$active" FENCE_ACTIVE NATIVE_BACKUP_STAGE_ACQUIRED
q fixture_origin -e 'SET SESSION lock_wait_timeout=2; START TRANSACTION; UPDATE parent SET balance=200 WHERE id=1; UPDATE child SET balance=200 WHERE id=1; COMMIT;'
assert_eq "$(q fixture_origin -e 'SELECT balance FROM parent WHERE id=1')" 200 INNODB_DML_REMAINS_AVAILABLE
expect_ddl_timeout(){
 local statement=$1
 if q -e "SET SESSION lock_wait_timeout=1; $statement" >/tmp/ddl-output 2>/tmp/ddl-error;then
  echo DDL_UNEXPECTEDLY_SUCCEEDED >&2;exit 1
 fi
 grep -q 'ERROR 1205 ' /tmp/ddl-error
}
expect_ddl_timeout 'ALTER TABLE fixture_origin.child ADD COLUMN fenced INT NULL;'
echo 'PASS NATIVE_DDL_BLOCKED'
expect_ddl_timeout 'ALTER TABLE fixture_other.unrelated ADD COLUMN fenced INT NULL;'
echo 'PASS FENCE_INSTANCE_WIDE_NOT_TENANT_LOCAL'
# A second backup session must not assume that its own fence is acquired.
if q -e 'SET SESSION lock_wait_timeout=1; BACKUP STAGE START;' >/tmp/second-backup-output 2>/tmp/second-backup-error;then
 echo SECOND_BACKUP_UNEXPECTEDLY_ACQUIRED >&2;exit 1
fi
grep -q 'ERROR 1205 ' /tmp/second-backup-error
echo 'PASS CONTENDING_BACKUP_SESSION_TIMES_OUT'
expect_ddl_timeout 'ALTER TABLE fixture_origin.child ADD COLUMN after_contention INT NULL;'
echo 'PASS CONTENDER_CANNOT_RELEASE_ORIGINAL_FENCE'

mariadb-dump --no-defaults --socket="$sock" -uroot --single-transaction --quick --skip-lock-tables --skip-triggers --skip-comments fixture_origin parent child >/tmp/fixture-fenced.sql
assert_eq "$(q -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='fixture_origin' AND TABLE_NAME='child' AND COLUMN_NAME='fenced';")" 0 DDL_NOT_APPLIED_DURING_BACKUP
printf '%s\n' 'BACKUP STAGE END;' "SELECT 'RELEASED';" >&3
read -r released <&4
assert_eq "$released" RELEASED EXPLICIT_RELEASE
q fixture_origin -e 'SET SESSION lock_wait_timeout=2; ALTER TABLE child ADD COLUMN fenced INT NULL;'
assert_eq "$(q -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='fixture_origin' AND TABLE_NAME='child' AND COLUMN_NAME='fenced';")" 1 DDL_ALLOWED_AFTER_RELEASE
printf '%s\n' 'BACKUP STAGE START;' 'BACKUP STAGE BLOCK_DDL;' "SELECT 'FENCE_ACTIVE';" >&3
read -r active <&4
assert_eq "$active" FENCE_ACTIVE SECOND_FENCE_ACQUIRED
exec 3>&-
exec 4<&-
wait "$fence"
q fixture_other -e 'SET SESSION lock_wait_timeout=2; ALTER TABLE unrelated ADD COLUMN fenced INT NULL;'
assert_eq "$(q -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='fixture_other' AND TABLE_NAME='unrelated' AND COLUMN_NAME='fenced';")" 1 DISCONNECT_RELEASES_FENCE
q fixture_restore </tmp/fixture-fenced.sql
assert_eq "$(q fixture_restore -e 'SELECT p.balance,c.balance FROM parent p JOIN child c ON p.id=c.parent_id;')" "$(printf '200\t200')" FENCED_DUMP_RESTORE_ROWS
assert_eq "$(q -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='fixture_restore' AND TABLE_NAME='child' AND COLUMN_NAME='fenced';")" 0 FENCED_DUMP_RESTORE_SCHEMA
echo 'RESULT=ISOLATED_NATIVE_DDL_FENCE_VERIFIED'
