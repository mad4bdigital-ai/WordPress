#!/usr/bin/env bash
# Compare a saved CCSS candidate with the public page in an isolated browser.
set -euo pipefail
umask 077
SITE="$1" HOST="$2" WP="$3" OUT="$4" IMAGE="$5" JOB_ID="$6"
PROFILE="${7:-}" FOCUS_WIDTH="${8:-}"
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
        "$profile_reference" "$RESULT/elementor-breakpoints-$1.json" >/dev/null
}

profile_reference=''
width_args=()
if [[ "$device" == desktop ]]; then
    profile_reference="$CANDIDATE/elementor-breakpoints.json"
    confirm_profile before
fi

case "$PROFILE" in
    '')
        [[ -z "$FOCUS_WIDTH" ]] || { echo 'CCSS_QA_DIAGNOSTIC_PROFILE_REQUIRED'; exit 2; }
        ;;
    lcp-trace|fold-images)
        [[ "$device" == desktop && "$FOCUS_WIDTH" =~ ^[0-9]{1,4}$ ]] ||
            { echo 'CCSS_LCP_TRACE_REQUIRES_DESKTOP_AND_FOCUS_WIDTH'; exit 2; }
        width_args=(--env=MAD4B_QA_DIAGNOSTIC=1 --env=MAD4B_QA_WIDTHS="$FOCUS_WIDTH")
        if [[ "$PROFILE" == fold-images ]]; then
            width_args+=(--env=MAD4B_QA_FOLD_IMAGES=1)
        fi
        ;;
    native-boundary|mobile-focus)
        [[ "$device" == mobile ]] ||
            { echo 'CCSS_MOBILE_PROFILE_REQUIRES_MOBILE_QUALIFICATION'; exit 2; }
        if [[ "$PROFILE" == mobile-focus ]]; then
            [[ "$FOCUS_WIDTH" =~ ^[0-9]{1,4}$ ]] ||
                { echo 'CCSS_MOBILE_FOCUS_REQUIRES_VIEWPORT_WIDTH'; exit 2; }
        else
            [[ -z "$FOCUS_WIDTH" ]] ||
                { echo 'CCSS_NATIVE_BOUNDARY_WIDTH_IS_DERIVED'; exit 2; }
        fi
        profile_reference="$RESULT/elementor-breakpoints-before.json"
        bash "$TOOLS/run-site.sh" "$SITE" responsive-plan > "$profile_reference"
        MAD4B_RESUME_ADAPTIVE_MAX="$(node -e '
            const profile = JSON.parse(require("node:fs").readFileSync(process.argv[1]));
            const mobile = profile.breakpoints.find(row=>row.name==="mobile"&&row.direction==="max");
            if (!mobile) throw Error("ELEMENTOR_ACTIVE_MOBILE_MAX_REQUIRED");
            console.log(mobile.value);
        ' "$profile_reference")"
        width_args=(--env=MAD4B_QA_DIAGNOSTIC=1)
        if [[ "$PROFILE" == mobile-focus ]]; then
            MAD4B_RESUME_WIDTHS="$FOCUS_WIDTH"
            width_args+=(--env=MAD4B_QA_FOLD_IMAGES=1)
        else
            MAD4B_RESUME_WIDTHS="$MAD4B_RESUME_ADAPTIVE_MAX,$((MAD4B_RESUME_ADAPTIVE_MAX+1))"
        fi
        ;;
    *)
        echo 'CCSS_QA_DIAGNOSTIC_PROFILE_INVALID'
        exit 2
        ;;
esac
if [[ "$device" == mobile ]]; then
    width_args+=(--env=MAD4B_QA_WIDTHS="$MAD4B_RESUME_WIDTHS"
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
if [[ -n "$profile_reference" ]]; then
    confirm_profile after
fi
printf 'CCSS_QUALITY_RECORDED %s\n' "$qualification_sha"
