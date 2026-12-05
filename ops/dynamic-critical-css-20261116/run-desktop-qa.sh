#!/usr/bin/env bash
# Isolated desktop performance or cross-engine layout evidence.
set -euo pipefail
umask 077
SITE="$1" HOST="$2" WP="$3" OUT="$4" IMAGE="$5" MODE="$6"
ENGINES="$(printenv MAD4B_LAYOUT_ENGINES || printf 'chromium,firefox,webkit')"
if [[ "$MODE" == responsive-qa ]]; then
    responsive_image="$(printenv MAD4B_RESPONSIVE_QA_IMAGE || true)"
    if [[ -n "$responsive_image" ]]; then
        [[ "$responsive_image" =~ ^mad4b-responsive-playwright:[0-9]+[.][0-9]+[.][0-9]+$ || "$responsive_image" =~ ^sha256:[a-f0-9]{64}$ ]] ||
            { echo 'INVALID_RESPONSIVE_QA_IMAGE' >&2; exit 2; }
        IMAGE="$responsive_image"
    elif docker image inspect mad4b-responsive-playwright:1.64.1 >/dev/null 2>&1; then
        IMAGE=mad4b-responsive-playwright:1.64.1
    fi
fi
TOOLS="$(cd -- "$(dirname -- "$0")" && pwd -P)"
COORDINATOR=/opt/mad4b-company-provisioning/ops/browser-qa-concurrency-v1/qa-coordinator.sh
LANGS="$(printenv MAD4B_DESKTOP_QA_LANGS || printf 'en,es')"
[[ "$LANGS" =~ ^[a-z]{2}(,[a-z]{2})*$ ]] || { echo 'INVALID_DESKTOP_QA_LOCALES' >&2; exit 2; }
mkdir -p "$OUT/$SITE"
JOB="$(mktemp -d "$OUT/$SITE/$MODE.XXXXXXXX")"
printf 'CSS_QA_DIR %s\n' "$JOB"
bash "$TOOLS/run-site.sh" "$SITE" responsive-plan > "$JOB/elementor-breakpoints.json"

browser_step() {
    bash "$COORDINATOR" manual /usr/bin/timeout 900 bash -c '
    set -euo pipefail
    tools="$1" wp="$2" job="$3" host="$4" langs="$5" image="$6" action="$7" engines="$8"
    # The report directory is private to the invoking owner.
    args=(--rm --init --pull=never --user="$(id -u):$(id -g)" --memory=1024m --cpus=1.3 --pids-limit=250
        --cap-drop=ALL --security-opt=no-new-privileges
        --volume="$tools/tools:/qa:ro" --volume="$job:/out"
        --env=MAD4B_SOURCE_SITE="https://$host" --env=MAD4B_LANGS="$langs"
        --env=NODE_PATH=/usr/src/app/node_modules)
    if [[ "$action" == responsive-qa ]]; then
        exec docker run "${args[@]}" --env=MAD4B_LAYOUT_ENGINES="$engines" \
            --entrypoint=node "$image" /qa/verify-responsive-layout.js
    fi
    if [[ "$action" == desktop-verify ]]; then
        exec docker run "${args[@]}" --env=MAD4B_CSS_DEVICE=desktop \
            --env=MAD4B_QA_LANGS="$langs" --entrypoint=node "$image" /qa/verify.js
    fi
    exec docker run "${args[@]}" --volume="$wp/litespeed/css:/source-css:ro" \
        --env=MAD4B_CSS_DEVICE=desktop --env=MAD4B_QA_LANGS="$langs" \
        --entrypoint=/bin/sh "$image" -ec "node /qa/capture.js && node /qa/assemble.js"
  ' css-qa "$TOOLS" "$WP" "$JOB" "$HOST" "$LANGS" "$IMAGE" "$1" "$ENGINES"
}

confirm_profile() {
    bash "$TOOLS/run-site.sh" "$SITE" responsive-plan > "$JOB/elementor-breakpoints-after.json"
    node "$TOOLS/tools/desktop-breakpoint-plan.js" "$HOST" \
        "$JOB/elementor-breakpoints.json" "$JOB/elementor-breakpoints-after.json" \
        > "$1"
}

rc=0
if [[ "$MODE" == responsive-qa ]]; then
    browser_step responsive-qa || rc=$?
    if [[ "$rc" != 0 && ! -s "$JOB/responsive-layout.json" ]]; then
        echo 'CSS_QA_HOLD_BROWSER_OR_CANDIDATE'
        exit "$rc"
    fi
else
    browser_step desktop-capture
    confirm_profile "$JOB/elementor-breakpoints-at-qualification.json"
    node "$TOOLS/tools/candidate-qualification.js" "$JOB" "$HOST" "$WP/litespeed/css"
    if [[ "$MODE" == desktop-qualify ]]; then
        exit 0
    fi
    browser_step desktop-verify || rc=$?
    if [[ "$rc" != 0 ]]; then
        echo 'CCSS_QUALITY_INCOMPLETE'
    fi
fi

confirm_profile "$JOB/elementor-breakpoints-confirmed.json"
echo 'CSS_QA_PROFILE_CONFIRMED_NOT_PUBLISHABLE'
exit "$rc"
