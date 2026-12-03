#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
GIBBON_VERSION=v30.0.03
GIBBON_SHA256=a7d750a727e80fb6f68740922096eeefba4a2334b09abd92d427cadffe74cf1f
if [[ -e "$ROOT/core" ]]; then
  echo "core/ already exists. Keep it or use a fresh checkout." >&2
  exit 1
fi
scratch="$(mktemp -d "$ROOT/.gibbon-install.XXXXXXXX")"
trap 'rm -rf -- "$scratch"' EXIT
curl --fail --location --silent --show-error \
  "https://github.com/GibbonEdu/core/releases/download/$GIBBON_VERSION/GibbonEduCore-InstallBundle.tar.gz" \
  -o "$scratch/gibbon.tar.gz"
(cd "$scratch" && printf '%s  gibbon.tar.gz\n' "$GIBBON_SHA256" | sha256sum --check)
mkdir "$scratch/core"
tar -xzf "$scratch/gibbon.tar.gz" -C "$scratch/core"
chmod -R a+rX "$scratch/core" "$ROOT/modules/QuranHifz"
mv -T "$scratch/core" "$ROOT/core"
