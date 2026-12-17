#!/bin/sh
# Pushes the result of resolve.sh as a branch.
#
#   branch.sh <area> <output directory of resolve.sh> <branch> <target branch>
#
# Expects a full checkout of the target branch with write access. Runs no
# package code: it copies the files of the area and nothing else. The branch is
# made anew every night. When someone else committed to it, for example to adapt
# the code to a new major, it stays as it is.
#
# Writes "sha" and "base" to $GITHUB_OUTPUT when there is something to test.
set -eu

AREA=$1 OUT=$2 BRANCH=$3 TARGET=$4
BOT_NAME="github-actions[bot]"
BOT_MAIL="41898282+github-actions[bot]@users.noreply.github.com"
. "$(dirname "$0")/common.sh"
. "$SCRIPTS/areas.sh"
cd "$ROOT"

BASE=$(git rev-parse HEAD)
OLD=$(git ls-remote origin "refs/heads/$BRANCH" | cut -f1)

if [ -n "$OLD" ]; then
  git fetch -q origin "$OLD"
  if git log --format='%ae%n%ce' "$BASE..$OLD" | grep -qvxF "$BOT_MAIL"; then
    echo "::notice::$BRANCH carries commits by others and stays as it is."
    exit 0
  fi
fi

if [ ! -s "$OUT/changes.txt" ]; then
  # The target is up to date, a branch left from a red night is obsolete. Its
  # pull request closes with it.
  if [ -n "$OLD" ]; then
    git push -q --force-with-lease="refs/heads/$BRANCH:$OLD" origin ":refs/heads/$BRANCH"
    echo "Deleted the obsolete branch $BRANCH."
  fi
  exit 0
fi

if [ "$(cat "$OUT/base")" != "$BASE" ]; then
  echo "::notice::$TARGET moved while $AREA was being resolved. The next run takes it up."
  exit 0
fi

area_files "$AREA" | while read -r file; do
  cat "$OUT/files/$file" > "$file"
  git add -- "$file"
done

{
  echo "Package updates $AREA, $(date -u +%F)"
  echo
  cat "$OUT/changes.txt"
} | git -c user.name="$BOT_NAME" -c user.email="$BOT_MAIL" commit -q -F -

SHA=$(git rev-parse HEAD)
# An empty lease means: the branch must not exist.
git push -q --force-with-lease="refs/heads/$BRANCH:$OLD" origin "$SHA:refs/heads/$BRANCH"
echo "$BRANCH is at $SHA."
{
  echo "sha=$SHA"
  echo "base=$BASE"
} >> "$GITHUB_OUTPUT"
