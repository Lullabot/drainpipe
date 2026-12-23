#!/usr/bin/env bash
# Install Composer dependencies and reapply patches when patch inputs change.
# See https://github.com/Lullabot/drainpipe/issues/1416
set -euo pipefail

script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
cli="$script_dir/composer-patch-inputs.php"
stamp="vendor/composer/.drainpipe-patch-fingerprint"

fingerprint() {
  php "$cli" fingerprint
}

installed_ok() {
  local file="vendor/composer/installed.json"
  [[ -f "$file" ]] || return 1
  case "${COMPOSER_NO_DEV-}" in
    1) grep -q '"dev": false' "$file" || return 1 ;;
    0) grep -q '"dev": true' "$file" || return 1 ;;
    *) return 0 ;;
  esac
}

if [[ "${1-}" == "--status" ]]; then
  # The task passes the mode as an argument so the check does not depend on
  # Task exporting env into status commands. An empty value is passthrough.
  if [[ $# -ge 2 ]]; then
    COMPOSER_NO_DEV=$2
  fi
  installed_ok || exit 1
  [[ -f "$stamp" ]] || exit 1
  current=$(fingerprint)
  recorded=$(<"$stamp")
  [[ "$current" == "$recorded" ]] || exit 1
  exit 0
fi

vendor_existed=0
if [[ -f vendor/composer/installed.json ]]; then
  vendor_existed=1
fi

before=""
if [[ -f "$stamp" ]]; then
  before=$(<"$stamp")
fi

composer install --optimize-autoloader

after=$(fingerprint)
if [[ "$vendor_existed" -eq 1 && "$before" != "$after" ]]; then
  strategy=$(php "$cli" strategy)
  case "$strategy" in
    repatch)
      # 2.x deletes patched packages and installs them again from the lock.
      # The follow-up install restores --optimize-autoloader.
      composer patches-repatch
      composer install --optimize-autoloader
      ;;
    remove)
      # 1.x applies patches only while a package is being installed.
      paths=$(php "$cli" install-paths)
      if [[ -n "$paths" ]]; then
        while IFS= read -r path; do
          [[ -n "$path" ]] || continue
          rm -rf -- "$path"
        done <<< "$paths"
        composer install --optimize-autoloader
      fi
      ;;
  esac
  after=$(fingerprint)
fi

mkdir -p vendor/composer
printf '%s\n' "$after" > "$stamp"
