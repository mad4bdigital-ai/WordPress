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
# Fixed synthetic schema mirrors relevant vendor columns, never a live database.
q <<'SQL'
CREATE DATABASE fixture_origin;
USE fixture_origin;
CREATE TABLE fixture_options (option_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, option_name VARCHAR(191) NOT NULL UNIQUE,option_value LONGTEXT NOT NULL,autoload VARCHAR(20) NOT NULL) ENGINE=InnoDB;
CREATE TABLE fixture_jet_post_types (id BIGINT AUTO_INCREMENT PRIMARY KEY,slug TEXT,status TEXT,labels LONGTEXT,args LONGTEXT,meta_fields LONGTEXT) ENGINE=InnoDB;
INSERT INTO fixture_options(option_name,option_value,autoload) VALUES ('fixture-old_zero','0','on'),('fixture-old_repeater','a:1:{i:0;i:7;}','off'),('unrelated','retain','on');
INSERT INTO fixture_jet_post_types(slug,status,labels,args,meta_fields) VALUES ('fixture-old','page','fixture-labels','fixture-args','fixture-fields'),('other','post-type','other-labels','other-args','other-fields');
SQL
db(){ q fixture_origin "$@"; }
mkfifo /tmp/fixture-migration.pipe
exec 3<>/tmp/fixture-migration.pipe
db --unbuffered </tmp/fixture-migration.pipe >/tmp/fixture-migration.log 2>/tmp/fixture-migration.err &
session=$!
printf '%s\n' "SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ;" "START TRANSACTION;" "SELECT option_name FROM fixture_options WHERE option_name LIKE 'fixture-old!_%' ESCAPE '!' FOR UPDATE;" "SELECT option_name FROM fixture_options WHERE option_name LIKE 'fixture-new!_%' ESCAPE '!' FOR UPDATE;" "SELECT id FROM fixture_jet_post_types FOR UPDATE;" "SELECT 'FENCED';" >&3
wait_for(){ for i in $(seq 1 60);do grep -qx "$1" /tmp/fixture-migration.log && return;kill -0 "$session" 2>/dev/null || { cat /tmp/fixture-migration.err >&2;return 1; };sleep 0.1;done;return 1; }
wait_for FENCED
echo PASS SYNTHETIC_TRANSACTION_LOCKS_ACQUIRED
blocked(){ if db -e "SET SESSION innodb_lock_wait_timeout=1; $1" >/tmp/fixture-competitor.out 2>/tmp/fixture-competitor.err;then echo "FAIL $2" >&2;exit 1;fi;grep -q 'ERROR 1205' /tmp/fixture-competitor.err;echo "PASS $2"; }
blocked "UPDATE fixture_options SET option_value='9' WHERE option_name='fixture-old_zero'" SOURCE_UPDATE_BLOCKED
blocked "INSERT INTO fixture_options(option_name,option_value,autoload) VALUES('fixture-new_zero','collision','off')" DESTINATION_INSERT_BLOCKED
blocked "INSERT INTO fixture_options(option_name,option_value,autoload) VALUES('fixture-old_extra','late','off')" SOURCE_PHANTOM_BLOCKED
blocked "INSERT INTO fixture_jet_post_types(slug,status) VALUES('fixture-new','page')" DEFINITION_PHANTOM_BLOCKED
printf '%s\n' "UPDATE fixture_options SET option_name=CONCAT('fixture-new_',SUBSTRING(option_name,13)) WHERE option_name LIKE 'fixture-old!_%' ESCAPE '!';" "UPDATE fixture_jet_post_types SET slug='fixture-new' WHERE id=1 AND slug='fixture-old' AND status='page';" "COMMIT;" "SELECT 'COMMITTED';" >&3
wait_for COMMITTED
printf 'quit\n' >&3
wait "$session"
exec 3>&-
assert_eq "$(db -e "SELECT COUNT(*) FROM fixture_options WHERE option_name LIKE 'fixture-new!_%' ESCAPE '!'")" 2 NEW_OPTIONS_COMMITTED
assert_eq "$(db -e "SELECT COUNT(*) FROM fixture_options WHERE option_name LIKE 'fixture-old!_%' ESCAPE '!'")" 0 OLD_OPTIONS_ABSENT_AT_COMMIT
assert_eq "$(db -e "SELECT COUNT(*) FROM fixture_jet_post_types WHERE id=1 AND slug='fixture-new' AND labels='fixture-labels' AND args='fixture-args' AND meta_fields='fixture-fields'")" 1 EXACT_DEFINITION_FIELDS_RETAINED
assert_eq "$(db -e "SELECT COUNT(*) FROM fixture_options WHERE option_name='unrelated' AND option_value='retain'")" 1 UNRELATED_RETAINED
# A pre-existing application request can still use its old identity AFTER commit.
# Show the limitation; do not represent the transaction as an application fence.
db -e "INSERT INTO fixture_options(option_name,option_value,autoload) VALUES('fixture-old_zero','stale-request','off')"
assert_eq "$(db -e "SELECT COUNT(*) FROM fixture_options WHERE option_name='fixture-old_zero'")" 1 STALE_WRITER_CAN_RECREATE_OLD_KEY
db -e "INSERT INTO fixture_jet_post_types(slug,status) VALUES('fixture-new','page')"
assert_eq "$(db -e "SELECT COUNT(*) FROM fixture_jet_post_types WHERE slug='fixture-new' AND status='page'")" 2 VENDOR_SLUG_NOT_UNIQUE_AFTER_COMMIT
echo RESULT=TRANSACTION_FENCE_NOT_APPLICATION_FENCE
