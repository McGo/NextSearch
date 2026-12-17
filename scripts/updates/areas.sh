# What an update area consists of. This file, locked-versions.txt and the
# scripts named after an area belong to this repository; everything else in this
# directory is shared with other projects and stays free of specifics.

# The only files an update of the area may change.
area_files() {
  case "$1" in
    backend) printf '%s\n' backend/composer.json backend/composer.lock ;;
    frontend) printf '%s\n' frontend/package.json frontend/package-lock.json ;;
    # compose.demo.yml and compose.migrate-minio.yml are left out on purpose:
    # no test starts them.
    images) printf '%s\n' docker/app/Dockerfile docker/web/Dockerfile docker-compose.yml ;;
    *) echo "Unknown area: $1" >&2; return 1 ;;
  esac
}

# The Dockerfile whose first image resolves the area, so the versions fit what
# the application later runs on. Empty: the script runs without a container.
area_dockerfile() {
  case "$1" in
    backend) echo docker/app/Dockerfile ;;
    frontend) echo docker/web/Dockerfile ;;
  esac
}
