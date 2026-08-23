#!/usr/bin/env bash
#
# Builds the distributable plugin ZIP.
#
# Produces dist/kanzoo-commerce-pages-<version>.zip containing only the runtime files: no dev
# tooling, no node_modules, no vendor, no VCS metadata. The archive's single top level
# directory is kanzoo-commerce-pages/, which is what WordPress expects on upload.
#
# Usage: bash tools/package.sh   (or: npm run package)

set -euo pipefail

ROOT="$( cd "$( dirname "${BASH_SOURCE[0]}" )/.." && pwd )"
SLUG="kanzoo-commerce-pages"
# Read the version from the plugin header — the same string WordPress reads.
VERSION="$( sed -n 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*\(.*\)$/\1/p' "${ROOT}/${SLUG}.php" | head -1 | tr -d '[:space:]' )"

if [ -z "${VERSION}" ]; then
	echo "Could not read the version from ${SLUG}.php" >&2
	exit 1
fi

ARCHIVE="${SLUG}-${VERSION}.zip"
DIST="${ROOT}/dist"
STAGE="${DIST}/${SLUG}"

rm -rf "${DIST}"
mkdir -p "${STAGE}"

# Runtime files only.
for item in \
	"kanzoo-commerce-pages.php" \
	"uninstall.php" \
	"readme.txt" \
	"README.md" \
	"CHANGELOG.md" \
	"includes" \
	"admin" \
	"public" \
	"templates" \
	"assets" \
	"languages" \
	"docs"
do
	if [ -e "${ROOT}/${item}" ]; then
		cp -R "${ROOT}/${item}" "${STAGE}/"
	fi
done

# Strip anything that should never ship.
# Repo-only material: tests and design captures are not runtime files.
rm -rf "${STAGE}/tests"
rm -rf "${STAGE}/docs/screenshots"
find "${STAGE}" -name '.DS_Store' -delete
find "${STAGE}" -name '*.map' -delete

cd "${DIST}"
zip -rq "${ARCHIVE}" "${SLUG}"
rm -rf "${STAGE}"

echo "Built ${DIST}/${ARCHIVE}"
unzip -l "${ARCHIVE}" | tail -1
