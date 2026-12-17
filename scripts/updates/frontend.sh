#!/bin/sh
# Raises the npm packages in frontend/.
#
#   frontend.sh <file for the list of changes>
#
# Takes every direct package to its latest version, majors included. Indirect
# ones move only where a direct one asks for it. Packages in locked-versions.txt
# stay within their line. Only package.json and package-lock.json are written,
# nothing is installed and no package script runs.
set -eu

CHANGES=$1
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
. "$(dirname "$0")/common.sh"
cd "$ROOT/frontend"

# A fixed version, so the behaviour does not change overnight. The packageManager
# field stays out of it, nothing here uses or tests it.
ncu() {
  npx --yes npm-check-updates@23.1.1 --dep prod,dev,optional "$@"
}

# With an existing lockfile `npm install` accepts incompatible peers and only
# warns. `npm ci` rejects such a lockfile, hence the cross-check.
resolve() {
  npm install --package-lock-only --ignore-scripts --no-audit --no-fund &&
    npm ci --dry-run --ignore-scripts --no-audit --no-fund > /dev/null
}

save() { cp package.json package-lock.json "$TMP/"; }
restore() { cp "$TMP/package.json" "$TMP/package-lock.json" .; }

# Every package of the lockfile. The key is the path, because the same package
# can be present in several versions.
all_versions() {
  node -e '
    const { packages } = JSON.parse(require("fs").readFileSync("package-lock.json"))
    for (const [path, entry] of Object.entries(packages))
      if (path) console.log(path.replace(/^node_modules\//, ""), entry.version)'
}

direct_versions() {
  node -e '
    const { packages } = JSON.parse(require("fs").readFileSync("package-lock.json"))
    const { dependencies, devDependencies } = packages[""]
    for (const name of Object.keys({ ...dependencies, ...devDependencies }))
      console.log(name, packages["node_modules/" + name].version)'
}

raise_locked() {
  while read -r package line; do
    case "$line" in
      0.*) target=patch ;;
      *) target=minor ;;
    esac
    ncu --upgrade --target "$target" --filter "$package" < /dev/null
  done < "$TMP/locked"
}

all_versions > "$TMP/all-before"
direct_versions > "$TMP/direct-before"
save
locked frontend > "$TMP/locked"
names=$(cut -d' ' -f1 "$TMP/locked" | paste -sd, -)

echo "== All packages to their latest version"
ncu --upgrade --target latest --reject "$names"
raise_locked

if ! resolve; then
  # One package that does not fit the others must not hold up the rest: first
  # everything within the allowed ranges, then one by one.
  echo "== Cannot be resolved together, now one by one"
  restore
  ncu --upgrade --target semver
  resolve

  ncu --jsonUpgraded --target latest --reject "$names" > "$TMP/open.json"
  node -p 'Object.keys(JSON.parse(require("fs").readFileSync(process.argv[1]))).join("\n")' \
    "$TMP/open.json" > "$TMP/open"
  while read -r package; do
    [ -n "$package" ] || continue
    save
    ncu --upgrade --target latest --filter "$package" < /dev/null
    if ! resolve < /dev/null; then
      restore
      echo "STAYS: $package cannot be resolved."
    fi
  done < "$TMP/open"
fi

all_versions > "$TMP/all-after"
direct_versions > "$TMP/direct-after"
check_locked frontend "$TMP/direct-after"

differences "$TMP/all-before" "$TMP/all-after" > "$TMP/all"
differences "$TMP/direct-before" "$TMP/direct-after" > "$CHANGES"
if [ -s "$TMP/all" ]; then
  echo "Lockfile in total: $(wc -l < "$TMP/all" | tr -d ' ') changed entries." >> "$CHANGES"
fi
