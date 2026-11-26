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
# Synthetic data only; bounded rows, CPU, memory and wall time in the lab runner.
# /proc/uptime is monotonic; record centiseconds, not wall-clock timestamps.
tick(){ awk '{split($1,a,"."); printf "%.0f\n",a[1]*100+substr(a[2]"00",1,2)}' /proc/uptime; }
row_digest(){
 q "$1" -e 'SELECT id,HEX(payload) FROM items ORDER BY id;' | sha256sum | cut -d' ' -f1
}
for n in 8192 32768;do
 q <<'SQL'
DROP DATABASE IF EXISTS fixture_origin;
DROP DATABASE IF EXISTS fixture_restore;
CREATE DATABASE fixture_origin;
CREATE DATABASE fixture_restore;
CREATE TABLE fixture_origin.items (id INT PRIMARY KEY, payload VARBINARY(512) NOT NULL, KEY payload_prefix(payload(32))) ENGINE=InnoDB;
SQL
 q fixture_origin -e "INSERT INTO items SELECT seq,CONCAT(SHA2(CONCAT('a',seq),256),SHA2(CONCAT('b',seq),256),SHA2(CONCAT('c',seq),256),SHA2(CONCAT('d',seq),256),REPEAT('synthetic-fixture-',14)) FROM seq_1_to_$n;"
 before=$(row_digest fixture_origin)
 mkfifo /tmp/bench.in /tmp/bench.out
 start=$(tick)
 timeout --kill-after=1 25 mariadb --no-defaults --socket="$sock" -uroot --batch --skip-column-names --unbuffered --skip-reconnect </tmp/bench.in >/tmp/bench.out 2>/tmp/bench-fence-error &
 fence=$!
 exec 3>/tmp/bench.in
 exec 4</tmp/bench.out
 printf '%s\n' 'SET SESSION lock_wait_timeout=2;' 'BACKUP STAGE START;' 'BACKUP STAGE BLOCK_DDL;' 'SELECT CONNECTION_ID();' >&3
 read -r -t 3 session <&4
 [[ "$session" =~ ^[0-9]+$ ]]
 captured_start=$(tick)
 timeout 15 mariadb-dump --no-defaults --socket="$sock" -uroot --single-transaction --quick --skip-lock-tables --skip-triggers --skip-comments fixture_origin items | gzip -6 > /tmp/bench.sql.gz
 captured_end=$(tick)
 printf '%s\n' 'SELECT CONNECTION_ID();' 'BACKUP STAGE END;' 'SELECT CONNECTION_ID();' >&3
 read -r -t 3 observed <&4
 read -r -t 3 released <&4
 [[ "$observed" == "$session" && "$released" == "$session" ]]
 end=$(tick)
 exec 3>&-
 exec 4<&-
 wait "$fence"
 rm /tmp/bench.in /tmp/bench.out
 gzip -t /tmp/bench.sql.gz
 raw=$(gzip -dc /tmp/bench.sql.gz | wc -c)
 compressed=$(stat -c %s /tmp/bench.sql.gz)
 artifact=$(sha256sum /tmp/bench.sql.gz | cut -d' ' -f1)
 restore_start=$(tick)
 gzip -dc /tmp/bench.sql.gz | q fixture_restore
 restore_end=$(tick)
 [[ "$(q fixture_restore -e 'SELECT COUNT(*) FROM items')" == "$n" ]]
 [[ "$(row_digest fixture_restore)" == "$before" ]]
 [[ "$(q fixture_restore -e "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='items' AND INDEX_NAME='payload_prefix'")" == 1 ]]
 printf 'FIXTURE rows=%s logical_bytes=%s compressed_bytes=%s capture_cs=%s fence_window_cs=%s restore_cs=%s artifact_sha256=%s restore_verified=true\n' "$n" "$raw" "$compressed" "$((captured_end-captured_start))" "$((end-start))" "$((restore_end-restore_start))" "$artifact"
 rm /tmp/bench.sql.gz
done
echo 'RESULT=ISOLATED_SYNTHETIC_THROUGHPUT_VERIFIED'
