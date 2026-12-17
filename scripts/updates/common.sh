# Shared functions of the update scripts, sourced by them. Runs under dash and
# the ash of Alpine, so no Bash extensions.

SCRIPTS=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$SCRIPTS/../.." && pwd)
LOCKED="$SCRIPTS/locked-versions.txt"

# Held back packages of an area, one "package line" per row.
locked() {
  awk -v area="$1" '$1 == area { print $2, $3 }' "$LOCKED"
}

# Fails when a held back package left its line. Expects "package version" rows.
# "fixed" entries are never touched by a script, there is nothing to compare.
check_locked() {
  locked "$1" > "$TMP/locked-check"
  awk '
    FILENAME == ARGV[1] { version[$1] = $2; next }
    $2 == "fixed" { next }
    !($1 in version) { print "Held back, but not in use: " $1; next }
    index(version[$1] ".", $2 ".") != 1 {
      print "Held back: " $1 " is at " version[$1] ", allowed is " $2
      failed = 1
    }
    END { exit failed }
  ' "$2" "$TMP/locked-check" >&2
}

# Compares two "package version" lists. Names go in backticks, otherwise GitHub
# takes npm scopes such as @types in a commit message for a person.
differences() {
  awk '
    FILENAME == ARGV[1] { old[$1] = $2; next }
    { new[$1] = 1 }
    !($1 in old) { print "`" $1 "` new: " $2; next }
    old[$1] != $2 { print "`" $1 "` " old[$1] " -> " $2 }
    END { for (name in old) if (!(name in new)) print "`" name "` removed: " old[name] }
  ' "$1" "$2" | sort
}
