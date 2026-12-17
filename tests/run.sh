#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
node --test --test-concurrency=1 tests/editor.test.mjs
npx --yes @wp-playground/cli@3.1.68 run-blueprint \
    --mount "$PWD/literary-universe:/wordpress/wp-content/plugins/literary-universe" \
    --mount "$PWD/tests:/tests" --blueprint tests/blueprint.json
