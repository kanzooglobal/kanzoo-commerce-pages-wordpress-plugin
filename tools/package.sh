#!/usr/bin/env bash
#
# Builds the distributable plugin ZIP.
#
# Produces dist/kanzoo-commerce-pages.zip containing only the runtime files: no dev
# tooling, no node_modules, no vendor, no VCS metadata.
#
# Usage: bash tools/package.sh   (or: npm run package)

set -euo pipefail

ROOT="$( cd "$( dirname "${BASH_SOURCE[0]}" )/.." && pwd )"
SLUG="kanzoo-commerce-pages"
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
zip -rq "${SLUG}.zip" "${SLUG}"
rm -rf "${STAGE}"

echo "Built ${DIST}/${SLUG}.zip"
unzip -l "${SLUG}.zip" | tail -1
