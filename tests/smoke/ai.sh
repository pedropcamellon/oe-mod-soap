#!/bin/sh

set -eu

if ! connection_output=$(docker compose exec -T --user apache openemr \
    php /module-source/bin/ai-check.php); then
    reference=$(printf '%s\n' "$connection_output" | sed -n 's/.* Reference: \([[:alnum:]]*\).*/\1/p')
    if [ -n "$reference" ]; then
        printf 'AI connection smoke check failed (reference %s).\n' "$reference"
    else
        printf '%s\n' 'AI connection smoke check failed.'
    fi
    exit 1
fi

if ! sample_output=$(docker compose exec -T --user apache openemr \
    php /module-source/bin/ai-check.php --refine-sample); then
    reference=$(printf '%s\n' "$sample_output" | sed -n 's/.* Reference: \([[:alnum:]]*\).*/\1/p')
    if [ -n "$reference" ]; then
        printf 'AI sample smoke check failed (reference %s).\n' "$reference"
    else
        printf '%s\n' 'AI sample smoke check failed.'
    fi
    exit 1
fi

case "$sample_output" in
    *"Synthetic sample refinement: success"*) ;;
    *)
        printf '%s\n' 'AI sample smoke check returned no success status.'
        exit 1
        ;;
esac

printf '%s\n' 'AI connection and synthetic refinement smoke checks passed.'
