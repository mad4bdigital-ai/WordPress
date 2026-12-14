#!/usr/bin/env bash
set -euo pipefail
[[ "$#" == 5 ]] || exit 64
src="$1"; live="$2"; container="$3"; origin="$4"; environment="$5"
app="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
mount="$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{println .Source}}{{end}}{{end}}' "$container")"
# A single exact mount, and the loaded WordPress functions, are independently
# bound before comparing the reviewed source and the mounted live bytes.
[[ "$mount" == "$live" ]] || { echo 'HOLD: RUNTIME_OWNER_MOUNT_UNVERIFIED'; exit 8; }
docker exec "$container" wp --allow-root eval "$(cat "$app/observe-runtime-owners.php.txt")" |
 python3 -B "$app/verify-runtime-owners.py" "$src" "$live" "$mount" "$origin" "$environment"
