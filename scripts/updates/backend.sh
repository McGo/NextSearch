#!/bin/sh
# Raises the Composer packages in backend/.
#
#   backend.sh <file for the list of changes>
#
# First a plain `composer update`, then the new majors of the direct packages
# one by one. Packages in locked-versions.txt stay within their line. Only
# composer.json and composer.lock are written, nothing is installed and no
# package script runs.
set -eu

CHANGES=$1
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
. "$(dirname "$0")/common.sh"
cd "$ROOT/backend"

export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1 COMPOSER_HOME="$TMP/composer"

versions() {
  php -r '
    $lock = json_decode(file_get_contents("composer.lock"), true);
    foreach ([...$lock["packages"], ...$lock["packages-dev"]] as $package) {
        echo $package["name"], " ", ltrim($package["version"], "v"), "\n";
    }'
}

# Direct packages with a new major, as "package constraint require|dev".
open_majors() {
  composer outdated --locked --direct --major-only --format=json > "$TMP/outdated.json"
  php -r '
    $project = json_decode(file_get_contents("composer.json"), true);
    $outdated = json_decode(file_get_contents($argv[1]), true);
    foreach ($outdated["locked"] ?? [] as $package) {
        $name = $package["name"];
        $dev = isset($project["require-dev"][$name]);
        $current = $project[$dev ? "require-dev" : "require"][$name];
        if ($current === "*" || ! preg_match("/^v?(\d+\.\d+)/", $package["latest"], $match)) {
            continue;
        }
        echo $name, " ^", $match[1], " ", $dev ? "dev" : "require", "\n";
    }' "$TMP/outdated.json"
}

versions > "$TMP/before"
locked backend > "$TMP/locked"

echo "== composer update"
set --
while read -r package line; do
  set -- "$@" --with "$package:$line.*"
done < "$TMP/locked"
composer update --with-all-dependencies --no-install --no-scripts --no-progress "$@"

echo "== Majors of the direct packages"
open_majors > "$TMP/majors"
while read -r package constraint kind; do
  if cut -d' ' -f1 "$TMP/locked" | grep -qxF "$package"; then
    echo "Held back: $package $constraint"
    continue
  fi
  set -- "$package:$constraint"
  [ "$kind" = dev ] && set -- --dev "$@"
  # When the resolution fails, Composer restores both files itself.
  if ! composer require --with-all-dependencies --no-install --no-scripts --no-progress "$@" < /dev/null; then
    echo "STAYS: $package $constraint cannot be resolved."
  fi
done < "$TMP/majors"

versions > "$TMP/after"
check_locked backend "$TMP/after"
composer validate --no-check-publish --no-check-all
differences "$TMP/before" "$TMP/after" > "$CHANGES"
