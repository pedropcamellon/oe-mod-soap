#!/bin/sh

set -eu

base_url="${OPENEMR_BASE_URL:-https://localhost:9310}"

curl --silent --show-error --fail --insecure --location "$base_url/interface/login/login.php" >/dev/null
docker compose exec -T --user apache openemr php /module-source/tests/smoke/lifecycle.php
curl --silent --show-error --fail --insecure --location "$base_url/interface/login/login.php" >/dev/null

printf '%s\n' 'OpenEMR remained available after module disable and unregister.'
