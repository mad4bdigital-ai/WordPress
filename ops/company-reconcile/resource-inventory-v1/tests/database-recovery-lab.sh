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
CREATE TABLE fixture_origin.items (id INT PRIMARY KEY, qty INT NOT NULL, revision INT NOT NULL) ENGINE=InnoDB;
INSERT INTO fixture_origin.items VALUES (1,10,1),(2,20,1);
SQL
rows(){ q "$1" -e 'SELECT id,qty,revision FROM items ORDER BY id'; }
schema(){ q -e "SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$1' AND TABLE_NAME='items' ORDER BY ORDINAL_POSITION"; }
initial_rows=$(rows fixture_origin | sha256sum | cut -d' ' -f1)
initial_schema=$(schema fixture_origin | sha256sum | cut -d' ' -f1)
mariadb-dump --no-defaults --socket="$sock" -uroot --single-transaction --skip-lock-tables fixture_origin items >/tmp/fixture-backup.sql
backup_sha=$(sha256sum /tmp/fixture-backup.sql | cut -d' ' -f1)
[[ -s /tmp/fixture-backup.sql && "$backup_sha" =~ ^[a-f0-9]{64}$ ]]
echo "PASS FIXTURE_BACKUP_DIGEST"
q fixture_origin <<'SQL'
START TRANSACTION;
UPDATE items SET qty=99 WHERE id=1;
ROLLBACK;
SQL
assert_eq "$(rows fixture_origin | sha256sum | cut -d' ' -f1)" "$initial_rows" DML_TRANSACTION_ROLLBACK
assert_eq "$(q fixture_origin -e 'UPDATE items SET qty=11, revision=revision+1 WHERE id=1 AND revision=1;SELECT ROW_COUNT();')" 1 DML_EXPECTED_REVISION_MATCH
assert_eq "$(q fixture_origin -e 'UPDATE items SET qty=99, revision=revision+1 WHERE id=1 AND revision=1;SELECT ROW_COUNT();')" 0 DML_STALE_REVISION_REJECTED
q fixture_origin <<'SQL'
START TRANSACTION;
UPDATE items SET qty=12 WHERE id=1;
ALTER TABLE items ADD COLUMN fixture_note INT NULL;
ROLLBACK;
SQL
assert_eq "$(q fixture_origin -e 'SELECT qty FROM items WHERE id=1')" 12 DDL_IMPLICIT_COMMIT_OBSERVED
assert_eq "$(q -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='fixture_origin' AND TABLE_NAME='items' AND COLUMN_NAME='fixture_note'")" 1 DDL_NOT_REVERSED_BY_ROLLBACK
q fixture_restore </tmp/fixture-backup.sql
assert_eq "$(rows fixture_restore | sha256sum | cut -d' ' -f1)" "$initial_rows" ISOLATED_RESTORE_ROWS_MATCH
assert_eq "$(schema fixture_restore | sha256sum | cut -d' ' -f1)" "$initial_schema" ISOLATED_RESTORE_SCHEMA_MATCH
echo "MARIADB_VERSION=$(q -e 'SELECT VERSION()')"
echo "FIXTURE_BACKUP_SHA256=$backup_sha"
echo 'RESULT=ISOLATED_FIXTURE_VERIFIED_NO_PRODUCTION_AUTHORITY'
