#!/usr/bin/env bash
# Linux deploy: pull, install production deps, back up, migrate. Run from anywhere.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
BRANCH="${1:-main}"
echo "==> Backing up database first"; bin/backup.sh
echo "==> Updating code ($BRANCH)"; git fetch origin "$BRANCH" && git merge --ff-only "origin/$BRANCH"
echo "==> Installing dependencies"; composer install --no-dev --optimize-autoloader --no-interaction
echo "==> Migrating"; php bin/migrate.php
echo "==> Done. Version: $(git rev-parse --short HEAD)"
