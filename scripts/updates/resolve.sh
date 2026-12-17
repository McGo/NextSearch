#!/bin/sh
# Raises the versions of one area in the working copy.
#
#   resolve.sh <area> [<output directory>]
#
# The output directory receives what the next step needs: the list of changes,
# the changed files and the commit they were made on. Without it the result is
# only printed, which is enough to try it out locally. This step runs package
# tools and therefore never gets write access to the repository.
set -eu

AREA=$1
. "$(dirname "$0")/common.sh"
. "$SCRIPTS/areas.sh"
cd "$ROOT"
area_files "$AREA" > /dev/null

if [ $# -gt 1 ]; then
  mkdir -p "$2"
  OUT=$(cd "$2" && pwd)
else
  OUT=$(mktemp -d)
  trap 'rm -rf "$OUT"' EXIT
fi
: > "$OUT/changes.txt"

dockerfile=$(area_dockerfile "$AREA")
if [ -n "$dockerfile" ]; then
  image=$(sed -nE 's/^FROM +([^ ]+).*/\1/p' "$dockerfile" | head -1)
  echo "== $AREA in $image"
  docker run --rm -v "$ROOT:/repo" -v "$OUT:/out" -w /repo --entrypoint sh \
    "$image" "scripts/updates/$AREA.sh" /out/changes.txt
else
  "$SCRIPTS/$AREA.sh" "$OUT/changes.txt"
fi

if [ ! -s "$OUT/changes.txt" ]; then
  echo "== $AREA: no new versions"
  exit 0
fi
echo "== $AREA: changes"
cat "$OUT/changes.txt"

[ $# -gt 1 ] || exit 0
git rev-parse HEAD > "$OUT/base"
area_files "$AREA" | while read -r file; do
  mkdir -p "$OUT/files/$(dirname "$file")"
  cp "$file" "$OUT/files/$file"
done
