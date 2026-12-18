#!/bin/sh

set -eu

script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
repo_root=$(CDPATH= cd -- "$script_dir/../.." && pwd)
compose_project=oe-mod-soap-it
down_after=0

if [ "$#" -gt 1 ] || { [ "$#" -eq 1 ] && [ "$1" != "--down" ]; }; then
    printf 'Usage: %s [--down]\n' "$0" >&2
    exit 2
fi
if [ "$#" -eq 1 ]; then
    down_after=1
fi

cd "$repo_root"

compose() {
    docker compose \
        --project-name "$compose_project" \
        --file "$repo_root/compose.yaml" \
        --file "$repo_root/compose.it.yaml" \
        "$@"
}

cleanup() {
    if [ "$down_after" -eq 1 ]; then
        compose down || true
    fi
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

printf 'Starting isolated Compose project %s.\n' "$compose_project"
compose up --detach mysql
wait_for_health mysql
compose up --no-deps composer
compose up --detach --no-deps openemr
wait_for_health openemr

compose exec --user apache --no-TTY openemr \
    php /module-source/tests/Integration/install.php
compose exec --user apache --no-TTY openemr \
    php /module-source/tests/Integration/seed.php seed

OE_SOAP_IT_COMPOSE_PROJECT="$compose_project" \
OE_SOAP_IT_BASE_URL=http://localhost:8311 \
    vendor/bin/phpunit --testsuite integration --fail-on-skipped
