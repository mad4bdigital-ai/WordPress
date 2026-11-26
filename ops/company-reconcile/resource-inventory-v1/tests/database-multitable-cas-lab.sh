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
# Fixed synthetic two-table transaction, no live database or caller SQL.
q <<'SQL'
CREATE DATABASE fixture_origin;
USE fixture_origin;
CREATE TABLE parent (id INT PRIMARY KEY, qty INT NOT NULL, revision INT NOT NULL) ENGINE=InnoDB;
CREATE TABLE child (id INT PRIMARY KEY, parent_id INT NOT NULL, qty INT NOT NULL, revision INT NOT NULL, FOREIGN KEY(parent_id) REFERENCES parent(id), CONSTRAINT fixture_qty_nonnegative CHECK(qty>=0)) ENGINE=InnoDB;
INSERT INTO parent VALUES (1,10,1),(2,99,1);
INSERT INTO child VALUES (1,1,20,1),(2,2,99,1);
DELIMITER //
CREATE PROCEDURE fixture_cas(IN expected_parent_rev INT, IN expected_parent_qty INT, IN expected_child_rev INT, IN expected_child_qty INT, IN new_qty INT)
proc:BEGIN
 DECLARE EXIT HANDLER FOR SQLEXCEPTION
 BEGIN
  ROLLBACK;
  RESIGNAL;
 END;
 START TRANSACTION;
 UPDATE parent SET qty=new_qty,revision=revision+1 WHERE id=1 AND revision=expected_parent_rev AND qty=expected_parent_qty;
 IF ROW_COUNT()<>1 THEN
  ROLLBACK;
  SELECT 'STALE_PARENT';
  LEAVE proc;
 END IF;
 UPDATE child SET qty=new_qty,revision=revision+1 WHERE id=1 AND parent_id=1 AND revision=expected_child_rev AND qty=expected_child_qty;
 IF ROW_COUNT()<>1 THEN
  ROLLBACK;
  SELECT 'STALE_CHILD';
  LEAVE proc;
 END IF;
 COMMIT;
 SELECT 'COMMITTED';
END//
DELIMITER ;
SQL
mkfifo /tmp/cas-a.in /tmp/cas-a.out
q --unbuffered fixture_origin </tmp/cas-a.in >/tmp/cas-a.out &
first=$!
exec 3>/tmp/cas-a.in
exec 4</tmp/cas-a.out
printf '%s\n' 'START TRANSACTION;' 'UPDATE parent SET qty=30,revision=revision+1 WHERE id=1 AND revision=1 AND qty=10;' 'SELECT ROW_COUNT();' >&3
read -r changed <&4
assert_eq "$changed" 1 FIRST_WRITER_MATCHED_PREIMAGE
# Second writer sees the original committed state, then races the same exact
# preimage while the first transaction holds its row lock.
q fixture_origin -e 'SET SESSION innodb_lock_wait_timeout=8; SELECT qty,revision FROM parent WHERE id=1; CALL fixture_cas(1,10,1,20,40);' >/tmp/cas-b.out 2>/tmp/cas-b.err &
second=$!
waiting=false
for i in $(seq 1 50);do
 if [[ "$(q -e 'SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS;')" -ge 1 ]];then waiting=true;break;fi
 if ! kill -0 "$second" 2>/dev/null;then break;fi
 sleep .1
done
[[ "$waiting" == true ]]
echo 'PASS COMPETING_TRANSACTION_OBSERVED_WAITING'
printf '%s\n' 'UPDATE child SET qty=30,revision=revision+1 WHERE id=1 AND revision=1 AND qty=20;' 'SELECT ROW_COUNT();' 'COMMIT;' "SELECT 'COMMITTED';" >&3
read -r changed <&4
read -r committed <&4
assert_eq "$changed" 1 FIRST_WRITER_CHILD_MATCHED
assert_eq "$committed" COMMITTED FIRST_WRITER_COMMITTED
exec 3>&-
exec 4<&-
wait "$first"
wait "$second"
assert_eq "$(cat /tmp/cas-b.out)" "$(printf '10\t1\nSTALE_PARENT')" COMPETING_STALE_WRITER_REJECTED
state(){ q fixture_origin -e 'SELECT p.qty,p.revision,c.qty,c.revision FROM parent p JOIN child c ON c.parent_id=p.id WHERE p.id=1 AND c.id=1;'; }
assert_eq "$(state)" "$(printf '30\t2\t30\t2')" BOTH_TABLES_COMMITTED
# Parent update matches, but child preimage does not. The first UPDATE must roll back.
assert_eq "$(q fixture_origin -e 'CALL fixture_cas(2,30,1,20,50);')" STALE_CHILD LATE_PREIMAGE_FAILURE
assert_eq "$(state)" "$(printf '30\t2\t30\t2')" PARTIAL_UPDATE_ROLLED_BACK
# Exact value check also rejects a same-revision but different expected value.
assert_eq "$(q fixture_origin -e 'CALL fixture_cas(2,31,2,30,50);')" STALE_PARENT SAME_REVISION_WRONG_VALUE_REJECTED
assert_eq "$(q fixture_origin -e 'CALL fixture_cas(2,30,2,30,60);')" COMMITTED FRESH_EXACT_PREIMAGE_COMMITTED
assert_eq "$(state)" "$(printf '60\t3\t60\t3')" FRESH_POSTIMAGE_MATCHED
assert_eq "$(q fixture_origin -e 'CALL fixture_cas(2,30,2,30,60);')" STALE_PARENT REPLAY_OF_COMMITTED_PREIMAGE_REJECTED
assert_eq "$(q fixture_origin -e 'SELECT p.qty,p.revision,c.qty,c.revision FROM parent p JOIN child c ON c.parent_id=p.id WHERE p.id=2 AND c.id=2;')" "$(printf '99\t1\t99\t1')" UNSELECTED_ROWS_PRESERVED
if q fixture_origin -e 'CALL fixture_cas(3,60,3,60,-1);' >/tmp/cas-error.out 2>/tmp/cas-error.log;then
 echo EXPECTED_CONSTRAINT_FAILURE_NOT_OBSERVED >&2;exit 1
fi
grep -q 'ERROR 4025 ' /tmp/cas-error.log
echo 'PASS CHILD_CONSTRAINT_ERROR_OBSERVED'
assert_eq "$(state)" "$(printf '60\t3\t60\t3')" SQL_EXCEPTION_FULL_TRANSACTION_ROLLBACK
echo 'RESULT=ISOLATED_MULTI_TABLE_CAS_VERIFIED'
