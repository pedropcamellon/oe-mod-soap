#!/bin/sh

set -eu

docker compose exec -T --user apache openemr \
    php /module-source/tests/Integration/seed.php
