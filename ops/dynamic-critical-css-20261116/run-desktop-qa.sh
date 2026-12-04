#!/usr/bin/env bash
# Isolated desktop measurements only. The mobile publisher never runs here.
set -euo pipefail
umask 077
SITE="$1" HOST="$2" WP="$3" OUT="$4" IMAGE="$5"
TOOLS="$(cd -- "$(dirname -- "$0")" && pwd -P)"
COORDINATOR=/opt/mad4b-company-provisioning/ops/browser-qa-concurrency-v1/qa-coordinator.sh
LANGS="$(printenv MAD4B_DESKTOP_QA_LANGS || printf 'en,es')"
[[ "$LANGS" =~ ^[a-z]{2}(,[a-z]{2})*$ ]] || { echo 'INVALID_DESKTOP_QA_LOCALES' >&2; exit 2; }
mkdir -p "$OUT/$SITE"
JOB="$(mktemp -d "$OUT/$SITE/desktop-qa.XXXXXXXX")"
printf 'DESKTOP_QA_DIR %s\n' "$JOB"
bash "$TOOLS/run-site.sh" "$SITE" desktop-plan > "$JOB/elementor-breakpoints.json"

if ! bash "$COORDINATOR" manual /usr/bin/timeout 900 bash -c '
    set -euo pipefail
    tools="$1" wp="$2" job="$3" host="$4" langs="$5" image="$6"
    exec docker run --rm --init --pull=never --memory=1024m --cpus=1.3 --pids-limit=250 \
        --cap-drop=ALL --security-opt=no-new-privileges \
        --volume="$tools/tools:/qa:ro" --volume="$wp/litespeed/css:/source-css:ro" --volume="$job:/out" \
        --env=MAD4B_SOURCE_SITE="https://$host" --env=MAD4B_LANGS="$langs" \
        --entrypoint=/bin/sh "$image" -ec \
        "export NODE_PATH=/usr/src/app/node_modules MAD4B_CSS_DEVICE=desktop MAD4B_QA_LANGS=\"\$MAD4B_LANGS\"; node /qa/capture.js; node /qa/assemble.js; node /qa/verify.js"
  ' desktop-css-qa "$TOOLS" "$WP" "$JOB" "$HOST" "$LANGS" "$IMAGE"
then
    echo 'DESKTOP_QA_HOLD_BROWSER_OR_CANDIDATE'
    exit 3
fi

bash "$TOOLS/run-site.sh" "$SITE" desktop-plan > "$JOB/elementor-breakpoints-after.json"
node "$TOOLS/tools/desktop-breakpoint-plan.js" "$HOST" \
    "$JOB/elementor-breakpoints.json" "$JOB/elementor-breakpoints-after.json" \
    > "$JOB/elementor-breakpoints-confirmed.json"
echo 'DESKTOP_QA_PROFILE_CONFIRMED_NOT_PUBLISHABLE'
