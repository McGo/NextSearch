#!/bin/sh
# Raises the image versions in the Dockerfiles and the Compose file.
#
#   images.sh <file for the list of changes>
#
# Only tags with a version are looked at, and a new one has to have the same
# shape: 8.5.13-nginx can become 8.5.14-nginx, node:24-alpine only another
# node:<number>-alpine. Images in locked-versions.txt stay within their line or,
# marked "fixed", exactly as they are. So does everything pinned to a digest.
# Nothing is pulled. Needs curl and jq.
set -eu

CHANGES=$1
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
. "$(dirname "$0")/common.sh"
. "$SCRIPTS/areas.sh"
cd "$ROOT"

# Every "image tag" in the files of the area.
references() {
  area_files images | while read -r file; do
    sed -nE 's/^[[:space:]]*(FROM|image:|COPY +--from=)[[:space:]]*([a-z0-9./_-]+):([A-Za-z0-9._-]+)([[:space:]].*)?$/\2 \3/p' "$file"
  done | sort -u
}

# "image version" rows, the version without prefix and suffix.
versions() {
  references | sed -nE 's/^([^ ]+) v?([0-9]+(\.[0-9]+)*).*$/\1 \2/p'
}

tags() {
  case "$1" in
    ghcr.io/*) registry=https://ghcr.io repository=${1#ghcr.io/} token_url="https://ghcr.io/token?" ;;
    */*) registry=https://registry-1.docker.io repository=$1 token_url="https://auth.docker.io/token?service=registry.docker.io&" ;;
    *) registry=https://registry-1.docker.io repository=library/$1 token_url="https://auth.docker.io/token?service=registry.docker.io&" ;;
  esac
  token=$(curl -fsS --retry 3 "${token_url}scope=repository:$repository:pull" | jq -r .token)
  next="/v2/$repository/tags/list?n=1000"
  while [ -n "$next" ]; do
    curl -fsS --retry 3 -D "$TMP/headers" -H "Authorization: Bearer $token" "$registry$next" > "$TMP/page"
    jq -r '.tags[]' "$TMP/page"
    next=$(tr -d '\r' < "$TMP/headers" | sed -nE 's/^[Ll]ink: *<([^>]+)>.*rel="next".*/\1/p')
  done
}

# The newest of the tags on stdin with the shape of $1 and within line $2.
newest() {
  jq -Rrn --arg tag "$1" --arg line "$2" '
    def parts: capture("^(?<prefix>v?)(?<version>[0-9]+(\\.[0-9]+)*)(?<suffix>.*)$");
    def numbers: .version | split(".") | map(tonumber);
    ($tag | parts) as $current
    | [inputs | select(test("^v?[0-9]")) | . as $name | parts
        | select(.prefix == $current.prefix and .suffix == $current.suffix)
        | select((numbers | length) == ($current | numbers | length))
        | select($line == "" or ((.version + ".") | startswith($line + ".")))
        | {name: $name, numbers: numbers}]
    | map(select(.numbers >= ($current | numbers)))
    | if length == 0 then $tag else max_by(.numbers).name end'
}

versions > "$TMP/before"
locked images > "$TMP/locked"

references > "$TMP/references"
while read -r image tag; do
  line=$(awk -v image="$image" '$1 == image { print $2 }' "$TMP/locked")
  case "$tag" in
    [0-9]* | v[0-9]*) ;;
    *) continue ;;
  esac
  if [ "$line" = fixed ]; then
    echo "Fixed: $image:$tag"
    continue
  fi
  tags "$image" > "$TMP/tags"
  new=$(newest "$tag" "$line" < "$TMP/tags")
  echo "$image:$tag: newest is $new"
  [ "$new" != "$tag" ] || continue
  from=$(printf '%s' "$image:$tag" | sed 's/[.]/[.]/g')
  area_files images | while read -r file; do
    sed -E "s|(^\|[[:space:]=])$from([[:space:]]\|\$)|\1$image:$new\2|" "$file" > "$TMP/file"
    cat "$TMP/file" > "$file"
  done
done < "$TMP/references"

versions > "$TMP/after"
check_locked images "$TMP/after"
differences "$TMP/before" "$TMP/after" > "$CHANGES"
