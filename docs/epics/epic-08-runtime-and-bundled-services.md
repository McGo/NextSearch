# Epic 08: Runtime and bundled services

> Concepts: [architecture.md](../architecture.md), [hosting.md](../hosting.md)
> Status: **in progress**
> Added on 2026-12-17 from git history and changelog. Acceptance criteria were not documented.

## Description

Versions 0.8.1 to 0.9.3 moved the images and the services shipped with them to current versions. Two things are left over.

## Tickets

### [E-08.01] Shared base image with php-fpm and nginx
- **Status:** done (2026-11-19)
- **Result:** The app image builds on `mirkohaaser/php` instead of FrankenPHP and runs as `www-data`. PHP security releases arrive through the base image. The images have been built for amd64 only since then.
- **Commits:** `7f65dbf`, `731d701`

### [E-08.02] SeaweedFS instead of MinIO
- **Status:** done (2026-12-14)
- **Concept:** [hosting.md](../hosting.md#moving-from-minio-to-seaweedfs)
- **Result:** The MinIO image is no longer available, so SeaweedFS is the bundled object store. `make migrate-minio` copies existing objects.
- **Commit:** `d4d7e15`

### [E-08.03] Current packages and services
- **Status:** done (2026-12-16)
- **Result:** PHP 8.5 as the minimum, updated packages in backend and frontend, new versions of Postgres, Meilisearch, Tika and Gotenberg.
- **Commits:** `788e4ad`, `a58e985`, `4fb434c`, `a49e2a3`

### [E-08.04] Publish images for arm64 again
- **Status:** open
- **Source:** [hosting.md](../hosting.md#publishing-maintainers) and the [changelog for 0.8.1](../../CHANGELOG.md#081--2026-10-21): arm64 is paused until the base image is available for it. On 2026-12-17 `mirkohaaser/php:8.5.13-nginx` existed for amd64 only.
- **Concept:** [hosting.md](../hosting.md#deploying-with-the-published-images)
- **Requires:** `mirkohaaser/php` for arm64. That image is built outside this repository.
- **Description:** Add arm64 to the publish workflow once the base image is there.
- **Acceptance criteria:**
  - [ ] The tag of `mirkohaaser/php` named in [`docker/app/Dockerfile`](../../docker/app/Dockerfile) is available for arm64.
  - [ ] A release publishes `nextsearch-app` and `nextsearch-web` for amd64 and arm64.
  - [ ] Both images start on an arm64 machine, and `/api/health` answers.
  - [ ] `hosting.md` and the head of `CHANGELOG.md` no longer call arm64 paused.
- **Files:** `.github/workflows/publish.yml`, `docs/hosting.md`, `CHANGELOG.md`

### [E-08.05] Bring the Unraid guide up to the current version
- **Status:** open
- **Priority:** high
- **Status note:** Not started, no branch, no merge request. The Tika 4 switch runs in the same repository on the branch `McGo/tika4`, to be agreed before the start. A release on Docker Hub only after Mirko's approval.
- **Source:** [unraid.md](../unraid.md) pins NextSearch 0.2.4 and combines it with Tika 4.3 and Gotenberg 9. According to the [changelog](../../CHANGELOG.md#0100--2026-12-17), a version before 0.10.0 must not meet Tika 4 because it would store bad texts. Office previews with Gotenberg 9 need at least [0.9.3](../../CHANGELOG.md#093--2026-12-16).
- **Concept:** [unraid.md](../unraid.md#recommended-the-compose-manager-plugin)
- **Description:** Name a version in the guide that fits the services next to it, and make sure a release does not leave it behind again.
- **Acceptance criteria:**
  - [ ] All NextSearch images in `unraid.md` carry the same version, 0.10.0 or later.
  - [ ] A stack built from the guide indexes a PDF with a text layer and a scanned PDF, and both are found by a word from their text.
  - [ ] The preview of an Office file appears.
  - [ ] The release steps in `CONTRIBUTING.md` mention the version in the guide, or a test fails when it is out of date.
- **Files:** `docs/unraid.md`, `CONTRIBUTING.md`
