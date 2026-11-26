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
CREATE TABLE fixture_origin.items (id INT PRIMARY KEY, qty INT NOT NULL) ENGINE=InnoDB;
INSERT INTO fixture_origin.items VALUES (1,100);
SQL
# A fixed, isolated fixture controller. No caller SQL, endpoint, or dump command.
start_fence(){
 local budget=$1
 mkfifo /tmp/controller.in /tmp/controller.out
 timeout --kill-after=1 "$budget" mariadb --no-defaults --socket="$sock" -uroot --batch --skip-column-names --unbuffered --skip-reconnect </tmp/controller.in >/tmp/controller.out 2>/tmp/controller-error &
 fence=$!
 exec 3>/tmp/controller.in
 exec 4</tmp/controller.out
 printf '%s\n' 'SET SESSION lock_wait_timeout=1;' 'BACKUP STAGE START;' 'BACKUP STAGE BLOCK_DDL;' 'SELECT CONNECTION_ID();' >&3
 read -r -t 3 session <&4
 [[ "$session" =~ ^[0-9]+$ ]]
}
check_session(){
 local observed
 printf '%s\n' 'SELECT CONNECTION_ID();' >&3
 read -r -t 2 observed <&4 && [[ "$observed" == "$session" ]]
}
close_fence(){
 exec 3>&-
 exec 4<&-
 local status=0
 wait "$fence" || status=$?
 rm /tmp/controller.in /tmp/controller.out
 return "$status"
}
release_fence(){
 local observed
 printf '%s\n' 'BACKUP STAGE END;' 'SELECT CONNECTION_ID();' >&3
 read -r -t 2 observed <&4 && [[ "$observed" == "$session" ]]
}
start_fence 12
echo 'PASS BOUNDED_SESSION_ACQUIRED'
check_session
echo 'PASS PRE_CAPTURE_SAME_CONNECTION'
timeout 5 mariadb-dump --no-defaults --socket="$sock" -uroot --single-transaction --quick --skip-lock-tables --skip-triggers --skip-comments fixture_origin items >/tmp/controller-fixture.sql
check_session
echo 'PASS POST_CAPTURE_SAME_CONNECTION'
release_fence
close_fence
echo 'PASS RELEASE_ACK_AND_SESSION_EXIT'
q fixture_restore </tmp/controller-fixture.sql
assert_eq "$(q fixture_restore -e 'SELECT qty FROM items WHERE id=1')" 100 RESTORE_AFTER_RELEASE
q fixture_origin -e 'SET SESSION lock_wait_timeout=2; ALTER TABLE items ADD COLUMN released INT NULL;'
echo 'PASS RELEASE_INDEPENDENT_DDL_READBACK'
start_fence 12
q -e "KILL $session;"
# No SIGPIPE or automatic reconnection should allow a lost session to pass.
if (trap '' PIPE; check_session) 2>/dev/null;then
 echo LOST_SESSION_UNEXPECTEDLY_ACCEPTED >&2;exit 1
fi
close_fence || true
echo 'PASS SESSION_LOSS_REJECTED'
q fixture_origin -e 'SET SESSION lock_wait_timeout=2; ALTER TABLE items ADD COLUMN loss_released INT NULL;'
echo 'PASS LOSS_CLEANUP_READBACK'
start_fence 2
# Keep the pipe open while the watchdog expires. A timeout is not success.
sleep 3
if (trap '' PIPE; check_session) 2>/dev/null;then
 echo EXPIRED_SESSION_UNEXPECTEDLY_ACCEPTED >&2;exit 1
fi
status=0;close_fence || status=$?
assert_eq "$status" 124 WATCHDOG_TIMEOUT_REJECTED
q fixture_origin -e 'SET SESSION lock_wait_timeout=2; ALTER TABLE items ADD COLUMN timeout_released INT NULL;'
echo 'PASS WATCHDOG_CLEANUP_READBACK'
echo 'RESULT=ISOLATED_BOUNDED_FENCE_SESSION_VERIFIED'
