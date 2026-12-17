#!/bin/sh
# Opens a pull request for an update that failed its tests, or brings the one
# from the previous night up to date.
#
#   pull-request.sh <area> <tested commit> <branch> <target branch> <url of the run>
#
# Needs gh with GH_TOKEN and GH_REPO.
set -eu

AREA=$1 SHA=$2 BRANCH=$3 TARGET=$4 RUN=$5
TITLE="Package updates $AREA: tests failed"
BODY=$(mktemp)
trap 'rm -f "$BODY"' EXIT

git fetch -q origin "$SHA"
{
  echo "The nightly update did not pass its tests: $RUN"
  echo
  echo '```'
  git log -1 --format=%b "$SHA" | tr -d '`'
  echo '```'
  echo
  echo "The next run replaces this state. To keep it, commit to \`$BRANCH\`; the nightly"
  echo "updates then leave the area alone until the branch is gone. To hold a package back,"
  echo "add it to \`scripts/updates/locked-versions.txt\`."
} > "$BODY"

number=$(gh pr list --head "$BRANCH" --base "$TARGET" --state open --json number --jq '.[0].number // empty')
if [ -n "$number" ]; then
  gh pr edit "$number" --title "$TITLE" --body-file "$BODY"
else
  gh pr create --head "$BRANCH" --base "$TARGET" --title "$TITLE" --body-file "$BODY"
fi
