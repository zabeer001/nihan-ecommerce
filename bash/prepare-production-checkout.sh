#!/usr/bin/env bash

set -Eeuo pipefail

# Run from the production checkout. Keep server edits recoverable without
# reapplying them over the reviewed source being deployed.
git fetch origin main
if ! git merge-base --is-ancestor HEAD FETCH_HEAD; then
    echo 'Production has commits not present on origin/main. Update stopped; no files were changed.' >&2
    exit 1
fi

declare -A selected=()
paths=()
add_path() {
    local path="$1"
    if [[ -z "${selected[${path}]:-}" ]]; then
        selected["${path}"]=1
        paths+=("${path}")
    fi
}

# Include staged and unstaged edits, even if the two happen to cancel out.
while IFS= read -r -d '' path; do add_path "${path}"; done < <(git diff --name-only -z)
while IFS= read -r -d '' path; do add_path "${path}"; done < <(git diff --cached --name-only -z)

# Only move untracked files that collide with the incoming checkout. Leave
# unrelated server files and ignored .env/storage/uploads in place.
declare -A incoming_files=() incoming_paths=()
while IFS= read -r -d '' path; do
    incoming_files["${path}"]=1
    candidate="${path}"
    while :; do
        incoming_paths["${candidate}"]=1
        [[ "${candidate}" == */* ]] || break
        candidate="${candidate%/*}"
    done
done < <(git ls-tree -r --name-only -z FETCH_HEAD)

while IFS= read -r -d '' path; do
    if [[ -n "${incoming_paths[${path}]:-}" ]]; then
        add_path "${path}"
        continue
    fi
    candidate="${path}"
    while [[ "${candidate}" == */* ]]; do
        candidate="${candidate%/*}"
        if [[ -n "${incoming_files[${candidate}]:-}" ]]; then
            add_path "${path}"
            break
        fi
    done
done < <(git ls-files --others --exclude-standard -z)

if (( ${#paths[@]} )); then
    label="production-before-deploy-$(date -u +%Y%m%dT%H%M%SZ)-$$"
    echo "Backing up ${#paths[@]} local path(s) before updating:"
    printf '  %s\n' "${paths[@]}"
    git --literal-pathspecs stash push --include-untracked --message "${label}" -- "${paths[@]}"
    echo "Server changes preserved in Git stash $(git rev-parse refs/stash)."
    echo 'Inspect later with git stash list and git stash show; do not pop it onto production automatically.'
fi

git merge --ff-only FETCH_HEAD
