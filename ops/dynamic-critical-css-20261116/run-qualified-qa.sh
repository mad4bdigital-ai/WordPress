#!/usr/bin/env bash
# Compare a saved CCSS candidate with the public page in an isolated browser.
set -euo pipefail
umask 077
SITE="$1" HOST="$2" WP="$3" OUT="$4" IMAGE="$5" JOB_ID="$6"
TOOLS="$(cd -- "$(dirname -- "$0")" && pwd -P)"
COORDINATOR=/opt/mad4b-company-provisioning/ops/browser-qa-concurrency-v1/qa-coordinator.sh

[[ "$JOB_ID" =~ ^[a-zA-Z0-9][a-zA-Z0-9._-]*$ ]] ||
    { echo 'CCSS_QA_RESUME_REQUIRES_SITE_JOB_ID' >&2; exit 2; }
ROOT="$(realpath -e -- "$OUT/$SITE")"
CANDIDATE="$ROOT/$JOB_ID"
[[ -d "$CANDIDATE" && ! -L "$CANDIDATE" ]] ||
    { echo 'CCSS_QA_RESUME_JOB_NOT_FOUND' >&2; exit 2; }

check_qualification() {
    MAD4B_CANDIDATES_FILE=candidates.json node "$TOOLS/tools/candidate-qualification.js" \
        --check "$CANDIDATE" "$HOST" "$WP/litespeed/css"
}

qualified="$(check_qualification)"
read -r device qualification_sha langs <<< "$qualified"

RESULT="$(mktemp -d "$ROOT/qa-resume.XXXXXXXX")"
printf 'CCSS_QUALITY_REPORT_DIR %s\n' "$RESULT"

confirm_profile() {
    bash "$TOOLS/run-site.sh" "$SITE" responsive-plan > "$RESULT/elementor-breakpoints-$1.json"
    node "$TOOLS/tools/desktop-breakpoint-plan.js" "$HOST" \
        "$CANDIDATE/elementor-breakpoints.json" "$RESULT/elementor-breakpoints-$1.json" >/dev/null
}

width_args=()
if [[ "$device" == desktop ]]; then
    confirm_profile before
else
    width_args=(--env=MAD4B_QA_WIDTHS="$MAD4B_RESUME_WIDTHS"
        --env=MAD4B_CSS_PRIORITY="$MAD4B_RESUME_PRIORITY" --env=MAD4B_CSS_PRELOAD="$MAD4B_RESUME_PRELOAD"
        --env=MAD4B_CSS_ADAPTIVE_MAX="$MAD4B_RESUME_ADAPTIVE_MAX")
fi

rc=0
bash "$COORDINATOR" manual /usr/bin/timeout 900 bash -c '
    set -euo pipefail
    tools="$1" candidate="$2" result="$3" host="$4" device="$5" langs="$6" image="$7"
    shift 7
    exec docker run --rm --init --pull=never --user="$(id -u):$(id -g)" \
        --memory=1024m --cpus=1.3 --pids-limit=250 --cap-drop=ALL --security-opt=no-new-privileges \
        --volume="$tools/tools:/qa:ro" --volume="$candidate:/qualified:ro" --volume="$result:/out" \
        --env=MAD4B_SOURCE_SITE="https://$host" --env=MAD4B_CSS_DEVICE="$device" \
        --env=MAD4B_QA_LANGS="$langs" --env=MAD4B_QUALIFIED_DIR=/qualified \
        --env=NODE_PATH=/usr/src/app/node_modules "$@" --entrypoint=node "$image" /qa/verify.js
  ' ccss-qa "$TOOLS" "$CANDIDATE" "$RESULT" "$HOST" "$device" "$langs" "$IMAGE" "${width_args[@]}" || rc=$?

if [[ "$rc" == 75 ]]; then
    echo 'CCSS_QUALITY_PENDING'
    exit "$rc"
fi
if [[ "$rc" != 0 || ! -s "$RESULT/verification.json" ]]; then
    echo 'CCSS_QUALITY_INCOMPLETE'
    exit "$((rc == 0 ? 2 : rc))"
fi
[[ "$(check_qualification)" == "$qualified" ]] || { echo 'CCSS_QUALITY_SOURCE_CHANGED'; exit 2; }
if [[ "$device" == desktop ]]; then
    confirm_profile after
fi
printf 'CCSS_QUALITY_RECORDED %s\n' "$qualification_sha"
