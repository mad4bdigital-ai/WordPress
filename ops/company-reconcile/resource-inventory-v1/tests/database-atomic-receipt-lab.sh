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
# WordPress-shaped option rows with synthetic exact serialized bytes.
# No PHP, WordPress cache, live receipt admission or signing in this fixture.
q <<'SQL'
CREATE DATABASE fixture_receipt;
USE fixture_receipt;
CREATE TABLE wp_options (
 option_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 option_name VARCHAR(191) NOT NULL UNIQUE,
 option_value LONGTEXT NOT NULL,
 autoload VARCHAR(20) NOT NULL DEFAULT 'off'
) ENGINE=InnoDB;
DELIMITER //
CREATE PROCEDURE fixture_seed(IN variant VARCHAR(20))
BEGIN
 DELETE FROM wp_options;
 INSERT INTO wp_options(option_name,option_value) VALUES
 ('mad4b_central_broker_job_v1_fixture','a:1:{s:5:"state";s:7:"claimed";}'),
 ('mad4b_central_broker_claim_v1_fixture','a:1:{s:5:"nonce";s:7:"fixture";}'),
 ('mad4b_fixture_database_pending','a:1:{s:7:"handoff";s:8:"evidence";}'),
 ('fixture_unrelated','preserve');
 IF variant='stale_claim' THEN
  UPDATE wp_options SET option_value='different' WHERE option_name='mad4b_central_broker_claim_v1_fixture';
 ELSEIF variant='missing_pending' THEN
  DELETE FROM wp_options WHERE option_name='mad4b_fixture_database_pending';
 ELSEIF variant='partial_finish' THEN
  INSERT INTO wp_options(option_name,option_value) VALUES ('mad4b_fixture_database_finish','receipt:evidence');
 END IF;
END//
CREATE PROCEDURE fixture_finish(IN expected VARBINARY(128), IN inject_failure BOOLEAN)
proc:BEGIN
 DECLARE job_value LONGTEXT DEFAULT NULL;
 DECLARE claim_value LONGTEXT DEFAULT NULL;
 DECLARE pending_value LONGTEXT DEFAULT NULL;
 DECLARE finish_value LONGTEXT DEFAULT NULL;
 DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
 START TRANSACTION;
 -- All competing finalizers lock the original job first.
 SELECT option_value INTO job_value FROM wp_options WHERE option_name='mad4b_central_broker_job_v1_fixture' FOR UPDATE;
 SELECT option_value INTO claim_value FROM wp_options WHERE option_name='mad4b_central_broker_claim_v1_fixture' FOR UPDATE;
 SELECT option_value INTO pending_value FROM wp_options WHERE option_name='mad4b_fixture_database_pending' FOR UPDATE;
 SELECT option_value INTO finish_value FROM wp_options WHERE option_name='mad4b_fixture_database_finish' FOR UPDATE;
 IF job_value IS NULL OR claim_value IS NULL OR pending_value IS NULL
    OR BINARY claim_value<>BINARY 'a:1:{s:5:"nonce";s:7:"fixture";}' THEN
  ROLLBACK; SELECT 'PREIMAGE_MISMATCH'; LEAVE proc;
 END IF;
 IF BINARY job_value=BINARY 'a:1:{s:5:"state";s:8:"finished";}'
    AND BINARY pending_value=BINARY CONCAT('verified:',expected)
    AND BINARY finish_value=BINARY CONCAT('receipt:',expected) THEN
  COMMIT; SELECT 'ALREADY_MATCHED'; LEAVE proc;
 END IF;
 IF finish_value IS NOT NULL THEN
  ROLLBACK; SELECT 'CONFLICT_OR_PARTIAL'; LEAVE proc;
 END IF;
 IF BINARY job_value<>BINARY 'a:1:{s:5:"state";s:7:"claimed";}'
    OR BINARY pending_value<>BINARY CONCAT('a:1:{s:7:"handoff";s:8:"',expected,'";}') THEN
  ROLLBACK; SELECT 'PREIMAGE_MISMATCH'; LEAVE proc;
 END IF;
 INSERT INTO wp_options(option_name,option_value)
 VALUES ('mad4b_fixture_database_finish',CONCAT('receipt:',expected));
 UPDATE wp_options SET option_value=CONCAT('verified:',expected)
 WHERE option_name='mad4b_fixture_database_pending' AND BINARY option_value=BINARY pending_value;
 IF ROW_COUNT()<>1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='PENDING_CAS_FAILED'; END IF;
 IF inject_failure THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='FIXTURE_LATE_FAILURE'; END IF;
 UPDATE wp_options SET option_value='a:1:{s:5:"state";s:8:"finished";}'
 WHERE option_name='mad4b_central_broker_job_v1_fixture' AND BINARY option_value=BINARY job_value;
 IF ROW_COUNT()<>1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='JOB_CAS_FAILED'; END IF;
 COMMIT; SELECT 'COMMITTED';
END//
DELIMITER ;
CALL fixture_seed('normal');
SQL
state(){ q fixture_receipt -e "SELECT option_name,HEX(option_value),autoload FROM wp_options ORDER BY option_name;"; }
before=$(state)
if q fixture_receipt -e "CALL fixture_finish('evidence',TRUE);" >/tmp/receipt-out 2>/tmp/receipt-err; then
 echo EXPECTED_FAILURE_MISSING >&2; exit 1
fi
grep -q FIXTURE_LATE_FAILURE /tmp/receipt-err
assert_eq "$(state)" "$before" LATE_FAILURE_FULL_ROLLBACK
assert_eq "$(q fixture_receipt -e "CALL fixture_finish('evidencE',FALSE);")" PREIMAGE_MISMATCH BYTE_EXACT_CASE_CHANGE_REJECTED
assert_eq "$(state)" "$before" STALE_PREIMAGE_NO_MUTATION
assert_eq "$(q fixture_receipt -e "CALL fixture_finish('evidence',FALSE);")" COMMITTED RECEIPT_AND_JOB_COMMITTED
committed=$(state)
assert_eq "$(q fixture_receipt -e "CALL fixture_finish('evidence',FALSE);")" ALREADY_MATCHED EXACT_REPLAY_IDEMPOTENT
assert_eq "$(state)" "$committed" EXACT_REPLAY_NO_MUTATION
assert_eq "$(q fixture_receipt -e "CALL fixture_finish('different',FALSE);")" CONFLICT_OR_PARTIAL CONFLICT_REJECTED
assert_eq "$(state)" "$committed" CONFLICT_NO_MUTATION
assert_eq "$(q fixture_receipt -e "SELECT option_value FROM wp_options WHERE option_name='fixture_unrelated';")" preserve UNRELATED_OPTION_PRESERVED
for variant in stale_claim missing_pending partial_finish; do
 q fixture_receipt -e "CALL fixture_seed('$variant');"
 before=$(state)
 expected=PREIMAGE_MISMATCH
 [[ "$variant" != partial_finish ]] || expected=CONFLICT_OR_PARTIAL
 assert_eq "$(q fixture_receipt -e "CALL fixture_finish('evidence',FALSE);")" "$expected" "REJECT_$variant"
 assert_eq "$(state)" "$before" "PRESERVE_$variant"
done
# Observe a blocked competing transaction, then release both contenders.
q fixture_receipt -e "CALL fixture_seed('normal');"
mkfifo /tmp/receipt-a.in /tmp/receipt-a.out
q --unbuffered fixture_receipt </tmp/receipt-a.in >/tmp/receipt-a.out &
first=$!
exec 3>/tmp/receipt-a.in
exec 4</tmp/receipt-a.out
printf '%s\n' 'START TRANSACTION;' "SELECT option_id FROM wp_options WHERE option_name='mad4b_central_broker_job_v1_fixture' FOR UPDATE;" >&3
read -r -t 3 locked <&4
[[ "$locked" =~ ^[0-9]+$ ]]
q fixture_receipt -e "SET SESSION innodb_lock_wait_timeout=8; CALL fixture_finish('evidence',FALSE);" >/tmp/receipt-b.out &
second=$!
waiting=false
for i in $(seq 1 50);do
 if [[ "$(q -e 'SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS;')" -ge 1 ]];then waiting=true;break;fi
 if ! kill -0 "$second" 2>/dev/null;then break;fi
 sleep .1
done
[[ "$waiting" == true ]]
echo 'PASS COMPETING_FINALIZER_WAIT_OBSERVED'
printf '%s\n' "INSERT INTO wp_options(option_name,option_value) VALUES ('mad4b_fixture_database_finish','receipt:evidence');" "UPDATE wp_options SET option_value='verified:evidence' WHERE option_name='mad4b_fixture_database_pending';" "UPDATE wp_options SET option_value=UNHEX('613a313a7b733a353a227374617465223b733a383a2266696e6973686564223b7d') WHERE option_name='mad4b_central_broker_job_v1_fixture';" 'COMMIT;' "SELECT 'FIRST_COMMITTED';" >&3
read -r -t 3 committed <&4
assert_eq "$committed" FIRST_COMMITTED FIRST_TRANSACTION_COMMITTED
exec 3>&-
exec 4<&-
wait "$first"
wait "$second"
assert_eq "$(cat /tmp/receipt-b.out)" ALREADY_MATCHED WAITING_FINALIZER_MATCHED_COMMITTED_RECEIPT
assert_eq "$(q fixture_receipt -e "CALL fixture_finish('evidence',FALSE);")" ALREADY_MATCHED POST_COMMIT_REPLAY_MATCHED
assert_eq "$(q fixture_receipt -e "SELECT COUNT(*) FROM wp_options WHERE option_name='mad4b_fixture_database_finish';")" 1 EXACTLY_ONE_FINISH_ROW
assert_eq "$(q fixture_receipt -e "SELECT COUNT(*) FROM wp_options WHERE (option_name='mad4b_fixture_database_finish' AND option_value='receipt:evidence') OR (option_name='mad4b_fixture_database_pending' AND option_value='verified:evidence') OR (option_name='mad4b_central_broker_job_v1_fixture' AND option_value LIKE '%finished%');")" 3 INDEPENDENT_COMMITTED_POSTIMAGE
echo 'RESULT=ISOLATED_ATOMIC_RECEIPT_VERIFIED'
