#!/bin/sh
# Takes a tested commit to the target branch.
#
#   merge.sh <tested commit> <its base> <branch> <target branch>
#
# Only when the target is still at the base the tests ran on. Otherwise the
# combination is untested, and the next run starts over from there.
set -eu

SHA=$1 BASE=$2 BRANCH=$3 TARGET=$4

tip=$(git ls-remote origin "refs/heads/$TARGET" | cut -f1)
if [ "$tip" != "$BASE" ]; then
  echo "::notice::$TARGET moved during the tests, nothing is merged. The next run takes it up."
  exit 0
fi

git fetch -q origin "$SHA"
# The lease closes the gap between the question above and the push.
git push -q --force-with-lease="refs/heads/$TARGET:$BASE" origin "$SHA:refs/heads/$TARGET"
echo "$TARGET is at $SHA."
git push -q --force-with-lease="refs/heads/$BRANCH:$SHA" origin ":refs/heads/$BRANCH"
