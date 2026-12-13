#!/usr/bin/env bash
set -Eeuo pipefail

HELPER="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)/prepare-production-checkout.sh"
TEST_ROOT="$(mktemp -d)"
trap 'rm -rf "$TEST_ROOT"' EXIT
export GIT_AUTHOR_NAME='Deploy test' GIT_AUTHOR_EMAIL='deploy@example.test'
export GIT_COMMITTER_NAME="$GIT_AUTHOR_NAME" GIT_COMMITTER_EMAIL="$GIT_AUTHOR_EMAIL"
export GIT_CONFIG_NOSYSTEM=1

git init --bare --initial-branch=main "${TEST_ROOT}/origin.git" >/dev/null
git clone "${TEST_ROOT}/origin.git" "${TEST_ROOT}/author" 2>/dev/null
cd "${TEST_ROOT}/author"
mkdir -p routes resources/js/backend/pages/orders public/build
printf '.env\nstorage/\n' > .gitignore
printf 'original\n' > routes/api.php
printf 'original\n' > resources/js/backend/pages/orders/OrderPage.jsx
printf 'original\n' > public/build/app.js
printf 'original\n' > staged.txt
git add .
git commit -qm 'Initial deployment'
git push -q origin main
git clone "${TEST_ROOT}/origin.git" "${TEST_ROOT}/server" 2>/dev/null

printf 'github routes\n' > routes/api.php
printf 'github orders\n' > resources/js/backend/pages/orders/OrderPage.jsx
printf 'github assets\n' > public/build/app.js
mkdir -p database/migrations
printf 'github migration\n' > database/migrations/2026_12_02_000001_add_order_deletion.php
git add .
git commit -qm 'Incoming release'
git push -q origin main

cd "${TEST_ROOT}/server"
printf 'server routes\n' > routes/api.php
printf 'server orders\n' > resources/js/backend/pages/orders/OrderPage.jsx
printf 'server assets\n' > public/build/app.js
printf 'staged server edit\n' > staged.txt
git add staged.txt
mkdir -p database/migrations storage/app/content
printf 'server migration\n' > database/migrations/2026_12_02_000001_add_order_deletion.php
printf 'keep secret\n' > .env
printf '{"title":"Keep story"}\n' > storage/app/content/our-story.json
printf 'keep unrelated file\n' > server-note.txt

bash "${HELPER}" > "${TEST_ROOT}/prepare.log" 2>&1 || { cat "${TEST_ROOT}/prepare.log"; exit 1; }
[[ "$(git rev-parse HEAD)" == "$(git rev-parse origin/main)" ]]
[[ "$(cat routes/api.php)" == 'github routes' ]]
[[ "$(cat resources/js/backend/pages/orders/OrderPage.jsx)" == 'github orders' ]]
[[ "$(cat database/migrations/2026_12_02_000001_add_order_deletion.php)" == 'github migration' ]]
[[ "$(git show 'stash@{0}:routes/api.php')" == 'server routes' ]]
[[ "$(git show 'stash@{0}:staged.txt')" == 'staged server edit' ]]
[[ "$(git show 'stash@{0}^3:database/migrations/2026_12_02_000001_add_order_deletion.php')" == 'server migration' ]]
[[ "$(cat .env)" == 'keep secret' ]]
[[ "$(cat storage/app/content/our-story.json)" == '{"title":"Keep story"}' ]]
[[ "$(cat server-note.txt)" == 'keep unrelated file' ]]

# A repeat update must not create another stash for unrelated server files.
STASH_BEFORE="$(git rev-parse refs/stash)"
bash "${HELPER}" >> "${TEST_ROOT}/prepare.log" 2>&1
[[ "$(git rev-parse refs/stash)" == "${STASH_BEFORE}" ]]

# A server-only commit must stop deployment before moving any local changes.
printf 'server commit\n' > committed.txt
git add committed.txt
git commit -qm 'Server-only commit'
printf 'unsaved edit\n' > routes/api.php
if bash "${HELPER}" >> "${TEST_ROOT}/prepare.log" 2>&1; then
    echo 'Expected a divergent production branch to be rejected.' >&2
    exit 1
fi
[[ "$(cat routes/api.php)" == 'unsaved edit' ]]
[[ "$(git rev-parse refs/stash)" == "${STASH_BEFORE}" ]]
echo 'PASS: conflicting source/migration preserved; runtime files retained; repeat update and divergence handled.'
