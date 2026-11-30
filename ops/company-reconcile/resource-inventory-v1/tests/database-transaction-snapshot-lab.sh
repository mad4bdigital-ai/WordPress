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
CREATE TABLE fixture_origin.parent (id INT PRIMARY KEY, balance INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE fixture_origin.child (id INT PRIMARY KEY, parent_id INT NOT NULL, balance INT NOT NULL, FOREIGN KEY(parent_id) REFERENCES parent(id)) ENGINE=InnoDB;
INSERT INTO fixture_origin.parent VALUES (1,100);
INSERT INTO fixture_origin.child VALUES (1,1,100);
SQL
# Persistent reader sees the same committed snapshot across both tables.
# Named pipes coordinate precisely, without relying on sleep for transaction order.
mkfifo /tmp/fixture-reader.in /tmp/fixture-reader.out
q --unbuffered fixture_origin </tmp/fixture-reader.in >/tmp/fixture-reader.out &
reader=$!
exec 3>/tmp/fixture-reader.in
exec 4</tmp/fixture-reader.out
printf '%s\n' 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ;' 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY;' 'SELECT balance FROM parent WHERE id=1;' >&3
read -r first <&4
assert_eq "$first" 100 SNAPSHOT_FIRST_TABLE
q fixture_origin <<'SQL'
START TRANSACTION;
UPDATE parent SET balance=200 WHERE id=1;
UPDATE child SET balance=200 WHERE id=1;
COMMIT;
SQL
printf '%s\n' 'SELECT balance FROM child WHERE id=1;' 'COMMIT;' 'SELECT balance FROM parent WHERE id=1;' >&3
read -r second <&4
read -r current <&4
assert_eq "$second" 100 SNAPSHOT_SECOND_TABLE_AFTER_CONCURRENT_COMMIT
assert_eq "$current" 200 NEW_TRANSACTION_SEES_COMMIT
exec 3>&-
exec 4<&-
wait "$reader"
# Capture the current committed state in one dump transaction, not one per table.
mariadb-dump --no-defaults --socket="$sock" -uroot --single-transaction --skip-lock-tables --skip-triggers --skip-comments fixture_origin parent child >/tmp/fixture-transaction.sql
q fixture_restore </tmp/fixture-transaction.sql
assert_eq "$(q fixture_restore -e 'SELECT p.balance,c.balance FROM parent p JOIN child c ON p.id=c.parent_id;')" "$(printf '200\t200')" RESTORED_CROSS_TABLE_INVARIANT
assert_eq "$(q fixture_restore -e "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE();")" 1 RESTORED_FOREIGN_KEY
echo "FIXTURE_BACKUP_SHA256=$(sha256sum /tmp/fixture-transaction.sql | cut -d' ' -f1)"
echo 'RESULT=ISOLATED_TRANSACTION_SNAPSHOT_AND_RESTORE_VERIFIED'
