#!/bin/sh

set -eu

script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
repo_root=$(CDPATH= cd -- "$script_dir/../.." && pwd)
compose_project=oe-mod-soap-e2e
model=qwen2.5:0.5b
down_after=0

if [ "${OPENEMR_TAG:-8.6.0}" != "8.6.0" ]; then
    printf '%s\n' 'The Playwright end-to-end test supports OPENEMR_TAG=8.6.0 only.' >&2
    exit 1
fi
export OPENEMR_TAG=8.6.0

if [ "${1:-}" = "--down" ]; then
    down_after=1
    shift
fi

cd "$repo_root"

compose() {
    docker compose \
        --project-name "$compose_project" \
        --file "$repo_root/compose.yaml" \
        --file "$repo_root/compose.e2e.yaml" \
        "$@"
}

cleanup() {
    exit_status=$?
    compose exec -T --user apache openemr \
        php /module-source/tests/Integration/seed.php cleanup-soap >/dev/null 2>&1 || true
    if [ "$down_after" -eq 1 ]; then
        if [ -z "${CI:-}" ] || [ "$exit_status" -eq 0 ]; then
            compose down || true
        fi
    fi
    exit "$exit_status"
}
trap cleanup EXIT

wait_for_health() {
    service=$1
    container_id=$(compose ps --quiet "$service")
    if [ -z "$container_id" ]; then
        printf 'Could not find the %s container in project %s.\n' "$service" "$compose_project" >&2
        return 1
    fi

    attempt=0
    while [ "$attempt" -lt 180 ]; do
        health=$(docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$container_id")
        if [ "$health" = healthy ]; then
            return 0
        fi
        attempt=$((attempt + 1))
        sleep 5
    done

    printf '%s did not become healthy; recent logs follow.\n' "$service" >&2
    compose logs --tail 80 "$service" >&2
    return 1
}

printf 'Starting isolated Compose project %s on ports 8312/9312.\n' "$compose_project"
compose up --detach mysql ollama
wait_for_health mysql
wait_for_health ollama

if ! compose exec -T ollama ollama list | awk 'NR > 1 { print $1 }' | grep -Fxq "$model"; then
    printf 'Pulling local Ollama model %s into the e2e project volume.\n' "$model"
    compose exec -T ollama ollama pull "$model"
fi

compose up --no-deps composer
compose up --detach --no-deps --force-recreate openemr
wait_for_health openemr

compose exec -T --user apache openemr php /module-source/tests/Integration/install.php
compose exec -T --user apache openemr php /module-source/tests/Integration/seed.php seed
compose exec -T --user apache openemr php /module-source/tests/Integration/seed.php seed-soap-note
compose exec -T --user apache openemr php /module-source/tests/e2e/configure.php

npm ci --no-audit --no-fund
OPENEMR_BASE_URL=http://localhost:8312 \
OE_USER="${OE_USER:-soap_it_user_a}" \
OE_PASS="${OE_PASS:-SoapItTest-2026!}" \
OE_ADMIN_USER="${OE_ADMIN_USER:-${OE_USER:-admin}}" \
OE_ADMIN_PASS="${OE_ADMIN_PASS:-${OE_PASS:-pass}}" \
    npm run test:e2e -- "$@"
