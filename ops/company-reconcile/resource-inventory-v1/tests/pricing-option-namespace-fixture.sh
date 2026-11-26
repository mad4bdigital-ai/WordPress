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
# Fixed fixture, no live database, no input identifiers, no generic executor.
q <<'SQL'
CREATE DATABASE fixture_origin;
USE fixture_origin;
CREATE TABLE fixture_options (option_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,option_name VARCHAR(191) NOT NULL UNIQUE,option_value LONGBLOB NOT NULL,autoload VARCHAR(20) NOT NULL) ENGINE=InnoDB;
CREATE TABLE fixture_pages (id INT PRIMARY KEY,slug VARCHAR(191) UNIQUE,definition LONGBLOB NOT NULL) ENGINE=InnoDB;
INSERT INTO fixture_pages VALUES (1,'fixture-old','synthetic-definition');
INSERT INTO fixture_options(option_name,option_value,autoload) VALUES
('fixture-old_zero','0','on'),
('fixture-old_empty','','off'),
('fixture-old_false','b:0;','off'),
('fixture-old_repeater','a:1:{i:0;a:2:{s:4:"name";s:7:"fixture";s:5:"price";i:0;}}','off'),
('fixture-old_opaque',UNHEX('005cffc3a900'),'no'),
('fixture-old_unregistered','retain','no'),
('unrelated','unchanged','on');
CREATE TABLE fixture_expected AS SELECT option_id,option_name,option_value,autoload FROM fixture_options WHERE LEFT(option_name,12)='fixture-old_';
ALTER TABLE fixture_expected ADD PRIMARY KEY(option_id);
DELIMITER //
CREATE PROCEDURE fixture_rename(IN fail_after_options BOOL)
proc:BEGIN
 DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
 START TRANSACTION;
 IF (SELECT COUNT(*) FROM fixture_pages WHERE slug='fixture-new')<>0 OR
    (SELECT COUNT(*) FROM fixture_options WHERE LEFT(option_name,12)='fixture-new_')<>0 THEN
    ROLLBACK; SELECT 'DESTINATION_CONFLICT'; LEAVE proc;
 END IF;
 IF (SELECT COUNT(*) FROM fixture_options WHERE LEFT(option_name,12)='fixture-old_')<>(SELECT COUNT(*) FROM fixture_expected)
 OR EXISTS(SELECT 1 FROM fixture_expected e LEFT JOIN fixture_options o USING(option_id)
 WHERE o.option_id IS NULL OR BINARY o.option_name<>BINARY e.option_name OR BINARY o.option_value<>BINARY e.option_value OR BINARY o.autoload<>BINARY e.autoload) THEN
    ROLLBACK; SELECT 'STALE_PREIMAGE'; LEAVE proc;
 END IF;
 UPDATE fixture_options o JOIN fixture_expected e USING(option_id)
 SET o.option_name=CONCAT('fixture-new_',SUBSTRING(e.option_name,13))
 WHERE BINARY o.option_name=BINARY e.option_name AND BINARY o.option_value=BINARY e.option_value AND BINARY o.autoload=BINARY e.autoload;
 IF ROW_COUNT()<>(SELECT COUNT(*) FROM fixture_expected) THEN ROLLBACK; SELECT 'STALE_PREIMAGE'; LEAVE proc; END IF;
 IF fail_after_options THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture late failure'; END IF;
 UPDATE fixture_pages SET slug='fixture-new' WHERE id=1 AND slug='fixture-old' AND definition='synthetic-definition';
 IF ROW_COUNT()<>1 THEN ROLLBACK; SELECT 'PAGE_CONFLICT'; LEAVE proc; END IF;
 COMMIT; SELECT 'COMMITTED';
END//
DELIMITER ;
SQL
db(){ q fixture_origin "$@"; }
old_count(){ db -e "SELECT COUNT(*) FROM fixture_options WHERE LEFT(option_name,12)='fixture-old_'"; }
new_count(){ db -e "SELECT COUNT(*) FROM fixture_options WHERE LEFT(option_name,12)='fixture-new_'"; }
slug(){ db -e 'SELECT slug FROM fixture_pages WHERE id=1'; }
assert_eq "$(old_count)" 6 INITIAL_OPTIONS
db -e "INSERT INTO fixture_options(option_name,option_value,autoload) VALUES('fixture-new_zero','collision','off')"
assert_eq "$(db -e 'CALL fixture_rename(0)')" DESTINATION_CONFLICT EXISTING_DESTINATION_REJECTED
assert_eq "$(old_count)" 6 CONFLICT_PRESERVES_SOURCE
db -e "DELETE FROM fixture_options WHERE option_name='fixture-new_zero'; UPDATE fixture_options SET option_value='1' WHERE option_name='fixture-old_zero'"
assert_eq "$(db -e 'CALL fixture_rename(0)')" STALE_PREIMAGE SAME_LENGTH_CHANGE_REJECTED
db -e "UPDATE fixture_options SET option_value='0' WHERE option_name='fixture-old_zero'"
if db -e 'CALL fixture_rename(1)' >/tmp/fixture-error.out 2>/tmp/fixture-error.log;then exit 1;fi
grep -q 'fixture late failure' /tmp/fixture-error.log
assert_eq "$(old_count)" 6 LATE_ERROR_OLD_KEYS_RETAINED
assert_eq "$(new_count)" 0 LATE_ERROR_NO_NEW_KEYS
assert_eq "$(slug)" fixture-old LATE_ERROR_PAGE_RETAINED
assert_eq "$(db -e 'CALL fixture_rename(0)')" COMMITTED ATOMIC_FIXTURE_RENAME
assert_eq "$(old_count)" 0 NO_DUPLICATE_OLD_STORAGE
assert_eq "$(new_count)" 6 ALL_PHYSICAL_KEYS_RETAINED
assert_eq "$(slug)" fixture-new PAGE_RENAMED
assert_eq "$(db -e "SELECT COUNT(*) FROM fixture_expected e JOIN fixture_options o USING(option_id) WHERE BINARY o.option_name=BINARY CONCAT('fixture-new_',SUBSTRING(e.option_name,13)) AND BINARY o.option_value=BINARY e.option_value AND BINARY o.autoload=BINARY e.autoload")" 6 EXACT_BYTES_IDS_AUTOLOAD
assert_eq "$(db -e "SELECT COUNT(*) FROM fixture_options WHERE option_name='fixture-new_missing'")" 0 NO_MISSING_DEFAULT_CREATED
assert_eq "$(db -e "SELECT option_value FROM fixture_options WHERE option_name='unrelated'")" unchanged UNRELATED_VALUE_PRESERVED
assert_eq "$(db -e 'CALL fixture_rename(0)')" DESTINATION_CONFLICT REPLAY_REJECTED
# Fixed reverse fixture, exact postimage comparison, no production rollback path.
db <<'SQL'
START TRANSACTION;
UPDATE fixture_options o JOIN fixture_expected e USING(option_id) SET o.option_name=e.option_name
WHERE BINARY o.option_name=BINARY CONCAT('fixture-new_',SUBSTRING(e.option_name,13)) AND BINARY o.option_value=BINARY e.option_value AND BINARY o.autoload=BINARY e.autoload;
UPDATE fixture_pages SET slug='fixture-old' WHERE id=1 AND slug='fixture-new';
COMMIT;
SQL
assert_eq "$(db -e 'SELECT COUNT(*) FROM fixture_expected e JOIN fixture_options o USING(option_id) WHERE BINARY o.option_name=BINARY e.option_name AND BINARY o.option_value=BINARY e.option_value AND BINARY o.autoload=BINARY e.autoload')" 6 REVERSE_EXACT_READBACK
assert_eq "$(new_count)" 0 REVERSE_NO_DUPLICATE_STORAGE
assert_eq "$(slug)" fixture-old REVERSE_PAGE_RESTORED
echo RESULT=ISOLATED_NAMESPACE_RENAME_VERIFIED
