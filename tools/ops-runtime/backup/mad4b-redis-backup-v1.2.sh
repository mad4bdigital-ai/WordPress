#!/usr/bin/env bash
# MAD4B Redis encrypted backup v1.2 — local only; no scheduling, upload, or pruning.
set -Eeuo pipefail
umask 077
MODE="${1:-}"
case "$MODE" in check|execute|retention-plan) ;; *) echo 'USAGE: mad4b-redis-backup-v1.2.sh check|execute|retention-plan' >&2; exit 2 ;; esac

CONTAINER='coolify-redis'
RECOVERY_DIR='/data/coolify/recovery'
RECIPIENT_FILE="$RECOVERY_DIR/recipient.txt"
BACKUP_DIR="$RECOVERY_DIR/redis-auto"
LOCKFILE='/run/lock/mad4b-redis-backup.lock'
RDB='/var/lib/docker/volumes/coolify-redis/_data/dump.rdb'
WAIT_MAX=120
INTERVAL=2
RETENTION_DAYS=14
RETENTION_KEEP=14

log() { printf '%s %s\n' "$(date -u +'%Y-%m-%dT%H:%M:%SZ')" "$*"; }
fail() { log "ERROR=$*" >&2; exit 1; }
[[ "$EUID" -eq 0 ]] || fail 'RUN_AS_ROOT_REQUIRED'
for c in docker age sha256sum flock mktemp install stat grep awk date find mv chmod rm sleep tr sed head; do command -v "$c" >/dev/null || fail "MISSING_COMMAND:$c"; done
[[ -d "$RECOVERY_DIR" && -s "$RECIPIENT_FILE" && -r "$RECIPIENT_FILE" ]] || fail 'RECIPIENT_OR_RECOVERY_MISSING'

if [[ "$MODE" == 'retention-plan' ]]; then
  log "RETENTION_PREVIEW_ONLY DAYS=$RETENTION_DAYS KEEP=$RETENTION_KEEP NO_DELETIONS"
  if [[ -d "$BACKUP_DIR" ]]; then
    find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name 'coolify-redis-*.complete' -printf 'BUNDLE | %f\n' | sort
    find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.rdb.age' -printf 'LEGACY_PRESERVED | %f\n' | sort
  fi
  exit 0
fi

[[ -S /var/run/docker.sock ]] || fail 'DOCKER_SOCKET_MISSING'
[[ "$(docker inspect --format '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" == true ]] || fail 'REDIS_NOT_RUNNING'
[[ -s "$RDB" && -r "$RDB" ]] || fail 'RDB_MISSING_OR_UNREADABLE'
redis() { docker exec "$CONTAINER" sh -c 'REDISCLI_AUTH="$REDIS_PASSWORD" exec redis-cli --no-auth-warning "$@"' sh "$@"; }
[[ "$(redis PING 2>/dev/null | tr -d '\r')" == PONG ]] || fail 'REDIS_AUTH_OR_CONNECTION_FAILED'
redis CONFIG GET dbfilename 2>/dev/null | tr -d '\r' | grep -Fxq dump.rdb || fail 'UNEXPECTED_REDIS_DBFILE'
redis CONFIG GET dir 2>/dev/null | tr -d '\r' | grep -Fxq /data || fail 'UNEXPECTED_REDIS_DIR'
docker exec "$CONTAINER" redis-check-rdb /data/dump.rdb >/dev/null 2>&1 || fail 'SOURCE_RDB_CHECK_FAILED'
if [[ "$MODE" == check ]]; then
  log 'CHECK=PASS REDIS=RUNNING AUTH=PASS RDB=VALID RECIPIENT=PRESENT'
  log 'NO_BACKUP_CREATED NO_SCHEDULE_ENABLED NO_UPLOAD NO_PRUNE'
  exit 0
fi

# The lock is also used by v1.0 so both revisions cannot run together.
exec 9>"$LOCKFILE"
flock -n 9 || fail 'ALREADY_RUNNING'
install -d -o root -g root -m 700 "$BACKUP_DIR"
workdir="$(mktemp -d "$BACKUP_DIR/.pending.XXXXXXXX")"
chmod 700 "$workdir"
cleanup() { [[ -z "${workdir:-}" ]] || rm -rf -- "$workdir"; }
trap cleanup EXIT
trap 'log "ERROR=INTERRUPTED" >&2; exit 130' INT
trap 'log "ERROR=TERMINATED" >&2; exit 143' TERM

wait_save_idle() {
  local i state
  for ((i=0; i<WAIT_MAX; i+=INTERVAL)); do
    state="$(redis INFO persistence 2>/dev/null | tr -d '\r')" || fail 'PERSISTENCE_INFO_FAILED'
    if grep -qx 'rdb_bgsave_in_progress:0' <<< "$state"; then
      grep -qx 'rdb_last_bgsave_status:ok' <<< "$state" || fail 'BGSAVE_STATUS_NOT_OK'
      return 0
    fi
    sleep "$INTERVAL"
  done
  fail 'BGSAVE_TIMEOUT'
}
# Redis 7.4 exposes rdb_saves as a monotonically increasing counter.
# LASTSAVE is second-granularity and can remain unchanged after a successful save.
persistence_field() {
  local key="$1" data
  data="$(redis INFO persistence 2>/dev/null | tr -d '\r')" || fail 'PERSISTENCE_INFO_FAILED'
  sed -n "s/^${key}://p" <<< "$data" | head -n 1
}
wait_save_idle
before="$(persistence_field rdb_saves)"
[[ "$before" =~ ^[0-9]+$ ]] || fail 'RDB_SAVES_COUNTER_INVALID'
answer="$(redis BGSAVE 2>&1)" || fail 'BGSAVE_REQUEST_FAILED'
[[ "$answer" == *'Background saving started'* ]] || fail 'BGSAVE_NOT_STARTED'
log 'BGSAVE=STARTED'
# After an accepted BGSAVE request, wait for an observed successful save
# whose rdb_saves exceeds the baseline. Read all fields from one INFO sample.
confirmed=0
for ((i=0; i<WAIT_MAX; i+=INTERVAL)); do
  state="$(redis INFO persistence 2>/dev/null | tr -d '\r')" || fail 'PERSISTENCE_INFO_FAILED'
  in_progress="$(sed -n 's/^rdb_bgsave_in_progress://p' <<< "$state" | head -n 1)"
  status="$(sed -n 's/^rdb_last_bgsave_status://p' <<< "$state" | head -n 1)"
  saves="$(sed -n 's/^rdb_saves://p' <<< "$state" | head -n 1)"
  [[ "$in_progress" =~ ^[01]$ && "$saves" =~ ^[0-9]+$ ]] || fail 'PERSISTENCE_FIELDS_INVALID'
  if [[ "$in_progress" == 0 ]]; then
    [[ "$status" == ok ]] || fail 'BGSAVE_STATUS_NOT_OK'
    if (( saves > before )); then confirmed=1; break; fi
  fi
  sleep "$INTERVAL"
done
[[ "$confirmed" == 1 ]] || fail 'BGSAVE_NOT_CONFIRMED_BY_RDB_SAVES'
log 'BGSAVE=CONFIRMED_BY_RDB_SAVES'

install -m 600 -o root -g root "$RDB" "$workdir/snapshot.rdb"
docker run --rm --network none --mount "type=bind,src=$workdir/snapshot.rdb,dst=/snapshot.rdb,readonly" --entrypoint redis-check-rdb redis:7-alpine /snapshot.rdb >"$workdir/rdb-check.log" 2>&1 || fail 'COPIED_RDB_INVALID'
grep -Fq 'RDB looks OK!' "$workdir/rdb-check.log" || fail 'COPIED_RDB_CHECK_MISSING_SUCCESS'

stamp="$(date -u +'%Y%m%dT%H%M%SZ')"
base="coolify-redis-$stamp-$$.rdb.age"
bundle="$BACKUP_DIR/coolify-redis-$stamp-$$.complete"
[[ ! -e "$bundle" ]] || fail 'BUNDLE_EXISTS'
age -R "$RECIPIENT_FILE" -o "$workdir/$base" "$workdir/snapshot.rdb" || fail 'ENCRYPTION_FAILED'
[[ -s "$workdir/$base" ]] || fail 'ENCRYPTION_EMPTY'
( cd "$workdir" && sha256sum "$base" > "$base.sha256" && sha256sum -c "$base.sha256" >/dev/null ) || fail 'STAGED_CHECKSUM_FAILED'
chmod 600 "$workdir/$base" "$workdir/$base.sha256"
rm -f -- "$workdir/snapshot.rdb" "$workdir/rdb-check.log"
# Atomic publication of the complete directory (encrypted data + checksum).
# Existing v1.0 loose backups are deliberately left untouched.
mv -T -- "$workdir" "$bundle" || fail 'BUNDLE_PUBLISH_FAILED'
workdir=''
log "EXECUTE=PASS BUNDLE=$bundle BACKUP=$bundle/$base BYTES=$(stat -c '%s' "$bundle/$base")"
log "SHA256_FILE=$bundle/$base.sha256"
log 'NO_SCHEDULE_ENABLED NO_UPLOAD NO_PRUNE'
