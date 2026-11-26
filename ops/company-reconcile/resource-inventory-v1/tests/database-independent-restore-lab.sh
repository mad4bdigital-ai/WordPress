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
# Only synthetic fixtures and disposable databases; no live endpoints.
schema_hash(){
 mariadb-dump --no-defaults --socket="$sock" -uroot --no-data --skip-triggers --skip-lock-tables --skip-add-locks --skip-add-drop-table --skip-comments "$1" parent child | sha256sum | cut -d' ' -f1
}
data_hash(){
 { q "$1" -e 'SELECT id,HEX(payload) FROM parent ORDER BY id;'; q "$1" -e 'SELECT id,parent_id,amount FROM child ORDER BY id;'; } | sha256sum | cut -d' ' -f1
}
measure(){
 local db=$1
 if [[ "${2:-}" == per-table ]];then
  local name query count schema rows
  for name in parent child;do
   case "$name" in
    parent) query='SELECT id,HEX(payload) FROM parent ORDER BY id;';;
    child) query='SELECT id,parent_id,amount FROM child ORDER BY id;';;
   esac
   schema=$(mariadb-dump --no-defaults --socket="$sock" -uroot --no-data --skip-triggers --skip-lock-tables --skip-add-locks --skip-add-drop-table --skip-comments "$db" "$name" | sha256sum | cut -d' ' -f1) || return 1
   rows=$(q "$db" -e "$query" | sha256sum | cut -d' ' -f1) || return 1
   count=$(q "$db" -e "SELECT COUNT(*) FROM $name;") || return 1
   printf 'TABLE %s schema=%s rows=%s count=%s\n' "$name" "$schema" "$rows" "$count"
  done
 fi
 printf 'schema_sha256=%s\n' "$(schema_hash "$db")"
 printf 'rows_sha256=%s\n' "$(data_hash "$db")"
 printf 'parent_rows=%s\n' "$(q "$db" -e 'SELECT COUNT(*) FROM parent;')"
 printf 'child_rows=%s\n' "$(q "$db" -e 'SELECT COUNT(*) FROM child;')"
 printf 'foreign_keys=%s\n' "$(q "$db" -e "SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE();")"
 printf 'table_count=%s\n' "$(q "$db" -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE();")"
}
# Optional timing evidence uses the same monotonic host clock for all
# observations. Existing strict capture logs are unchanged by default.
fence_event(){
 if [[ "${3:-}" == timed ]];then
  local tick
  read -r tick _ </proc/uptime
  printf 'FENCE %s %s %s\n' "$1" "$2" "$tick" >&2
 fi
}
case "$1" in
 capture)
 q <<'SQL'
CREATE DATABASE fixture_origin;
USE fixture_origin;
CREATE TABLE fixture_origin.parent (id INT PRIMARY KEY,payload VARBINARY(256) NOT NULL) ENGINE=InnoDB;
CREATE TABLE fixture_origin.child (id INT PRIMARY KEY,parent_id INT NOT NULL,amount INT NOT NULL,FOREIGN KEY(parent_id) REFERENCES parent(id)) ENGINE=InnoDB;
INSERT INTO fixture_origin.parent SELECT seq,CONCAT(SHA2(seq,256),REPEAT('fixture-',16)) FROM seq_1_to_4096;
INSERT INTO fixture_origin.child SELECT seq,1+MOD(seq-1,4096),seq*3 FROM seq_1_to_8192;
SQL
 mkfifo /tmp/independent.in /tmp/independent.out
 timeout --kill-after=1 20 mariadb --no-defaults --socket="$sock" -uroot --batch --skip-column-names --unbuffered --skip-reconnect </tmp/independent.in >/tmp/independent.out 2>/tmp/fence-error &
 fence=$!
 exec 3>/tmp/independent.in
 exec 4</tmp/independent.out
 printf '%s\n' 'SET SESSION lock_wait_timeout=2;' 'BACKUP STAGE START;' 'BACKUP STAGE BLOCK_DDL;' 'SELECT CONNECTION_ID();' >&3
 read -r -t 3 session <&4
 [[ "$session" =~ ^[0-9]+$ ]]
 fence_event ACQUIRED "$session" "${3:-}"
 before=$(measure fixture_origin "${2:-}")
 fence_event PRE_CAPTURE_CHECK "$session" "${3:-}"
 timeout 10 mariadb-dump --no-defaults --socket="$sock" -uroot --single-transaction --quick --skip-lock-tables --skip-triggers --skip-comments fixture_origin parent child | gzip -6 >/tmp/fixture.sql.gz
 fence_event CAPTURE_COMPLETE "$session" "${3:-}"
 after=$(measure fixture_origin "${2:-}")
 [[ "$before" == "$after" ]]
 printf '%s\n' 'SELECT CONNECTION_ID();' >&3
 read -r -t 3 observed <&4
 fence_event POST_CAPTURE_CHECK "$observed" "${3:-}"
 printf '%s\n' 'BACKUP STAGE END;' 'SELECT CONNECTION_ID();' >&3
 read -r -t 3 released <&4
 fence_event RELEASED "$released" "${3:-}"
 [[ "$observed" == "$session" && "$released" == "$session" ]]
 exec 3>&-
 exec 4<&-
 wait "$fence"
 gzip -t /tmp/fixture.sql.gz
 printf '%s\n' "$before" >&2
 printf 'artifact_sha256=%s\n' "$(sha256sum /tmp/fixture.sql.gz | cut -d' ' -f1)" >&2
 printf 'capture_session=%s\npost_session=%s\nrelease_session=%s\n' "$session" "$observed" "$released" >&2
 echo 'RESULT=FIXTURE_CAPTURE_COMPLETE' >&2
 cat /tmp/fixture.sql.gz
 ;;
 restore)
 cat >/tmp/fixture.sql.gz
 gzip -t /tmp/fixture.sql.gz
 q -e 'CREATE DATABASE fixture_restore;'
 gzip -dc /tmp/fixture.sql.gz | q fixture_restore
 measure fixture_restore "${2:-}"
 printf 'artifact_sha256=%s\n' "$(sha256sum /tmp/fixture.sql.gz | cut -d' ' -f1)"
 echo 'RESULT=FIXTURE_RESTORE_COMPLETE'
 ;;
 *) exit 2;;
esac
