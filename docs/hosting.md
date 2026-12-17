# Hosting NextSearch

The bundled `docker compose up` runs everything on one host: the app, the
workers, and the backing services (Postgres, Redis, Meilisearch, SeaweedFS, Tika,
Gotenberg). That is the simplest way to run NextSearch, and nothing here is
required to use it.

This document covers the opposite case: running the application against your
own external Postgres, Redis and S3, and moving an existing local setup onto a
server.

## Using external backing services

Every backing host defaults to the bundled container but can be pointed
elsewhere through the environment. Set the values in your `.env`:

| Service | Variables | Notes |
|---|---|---|
| Postgres | `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | e.g. an RDS endpoint |
| Redis | `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` | leave the password unset for auth-less Redis |
| Meilisearch | `MEILISEARCH_HOST`, `MEILI_MASTER_KEY` | `MEILISEARCH_HOST` includes the scheme and port |
| S3 | `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ROOT` | see below |

Once a service points at an external host, stop the bundled one so it isn't
started needlessly. Remove (or comment out) that service's block in
`docker-compose.yml` **and** the matching entry under `depends_on:` of the
`app`, `worker` and `scheduler` services. What stays local is the application
itself — `app`, `web`, `worker`, `scheduler` — plus `tika` and, if previews
are on, `gotenberg`.

`tika` is best kept as it is. Its version, the presets in `tika_config` and NextSearch belong
together. With your own compose file, take over the service and its configuration whenever
you update; until both fit, documents wait and the status page shows Tika as not ready.

Redis, Meilisearch and SeaweedFS have no published port by design; an external
Redis or Meilisearch must be reachable from the application containers over the
network you run them on.

### Highly available Redis (Sentinel)

For a failover-capable Redis, point the app at your sentinels instead of a
single host:

```
REDIS_SENTINELS=sentinel1:26379,sentinel2:26379,sentinel3:26379
REDIS_SENTINEL_SERVICE=mymaster
REDIS_PASSWORD=your-data-node-password
```

The Redis client then switches to `predis` automatically (Sentinel isn't
supported by phpredis in Laravel without a custom connector), discovers the
current master through the sentinels, and follows a failover. `REDIS_HOST` is
ignored while `REDIS_SENTINELS` is set. Queue, cache and session all ride on the
same connection, so they all become highly available together.

**ACL note:** Predis runs the `ROLE` command on the data nodes to verify the
sentinel-discovered master. `ROLE` is in Redis's `@dangerous` ACL category, so a
restrictive ACL user (`+@all -@dangerous`) will fail with a permission error and
the app returns 500 on every route. Grant the user `ROLE` explicitly — e.g.
`... +@all -@dangerous +role`. The sentinels themselves need no client auth from
the app; only the data-node user does.

### Real S3 instead of SeaweedFS

Point the `AWS_*` values at your provider, clear `AWS_ENDPOINT`, and set
`AWS_USE_PATH_STYLE_ENDPOINT=false`. Then drop the `seaweedfs` service as above.

**A subfolder inside the bucket.** Set `AWS_ROOT` to keep every NextSearch
object under one prefix instead of at the bucket root:

```
AWS_ROOT=nextsearch
```

Preview images and text blobs are then written under `nextsearch/…` in the
bucket. Leave it empty to use the bucket root. Changing it later does not move
existing objects — set it before the first index, or re-index afterwards.

### Moving from MinIO to SeaweedFS

Up to 0.8.2 the bundled object store was MinIO. Its project is archived and the image has
been withdrawn from Docker Hub, so a fresh install could no longer pull it. An installation
that still has the image keeps running, also with newer app and web images: to NextSearch
both stores are plain S3. So the move does not have to happen together with an update, but
it should happen.

Have enough free disk space for a second copy of the objects and the new images. Without a
source checkout you need `docker-compose.yml` and `compose.migrate-minio.yml` from the
release, and run the two commands behind `make migrate-minio` yourself (see the `Makefile`).

1. Stop the services that write to the store: `docker compose stop worker scheduler`.
   Otherwise whatever they write during the copy is missing afterwards.
2. Replace `docker-compose.yml` with the new one. In `.env`, set
   `AWS_ENDPOINT=http://seaweedfs:8333`. Leave `MINIO_ROOT_USER` and `MINIO_ROOT_PASSWORD`
   in place for now — the copy signs in to the old store with them.
3. Copy the objects:

   ```
   make migrate-minio
   ```

4. Start the new version with `docker compose up -d`.

Skipping step 3 loses what is not rebuilt from Nextcloud, above all an uploaded logo and
the images of instances and folders. Previews and extracted text would come back with a
full re-index.

The copy never overwrites an object that already exists in the new store, so it can be
repeated. The old volume (`nextsearch_minio_data`) stays untouched; remove it with
`docker volume rm` once everything looks right, and drop the two `MINIO_*` lines.

## Splitting web and app across compose files

You can run the web and app containers from separate compose files — for
example a frontend stack and a backend stack on a shared external network. The
web container reaches the backend through `NUXT_BACKEND_URL`, read at runtime by
the `/api` proxy (a Nitro server route, so the target isn't baked into the
image). Point it at whatever the backend is called on your shared network:

```
# on the web stack
NUXT_BACKEND_URL=http://nextsearch-app:8080
```

The backend must be reachable from the web container on that network, and both
must share the session origin — the browser only ever talks to the web
container, which proxies `/api` onward, so the session cookie and CSRF keep
working. Nothing else about the container is host-specific.

## Deploying with the published images

Locally, `docker compose up` builds the app and web images from source. On a
server you don't need the source or a build step — the images are published to
Docker Hub and you only pull them.

`mirkohaaser/nextsearch-app` and `mirkohaaser/nextsearch-web` are built
for amd64 by the `Publish` GitHub Actions workflow. A version
tag `v1.2.0` publishes the pinned tags `1.2.0` and `1.2` automatically; `latest`
(the bleeding edge) is published only on demand, by running the workflow
manually from `main`. Deploy from a pinned version, not `latest`.

On the server, point the two image variables at a pinned version in your
`.env` — pin a version rather than `latest` so a deploy is reproducible:

```
APP_IMAGE=mirkohaaser/nextsearch-app:1.2.0
WEB_IMAGE=mirkohaaser/nextsearch-web:1.2.0
```

Then pull and start — no build, no source checkout:

```
docker compose pull
docker compose up -d
```

To upgrade, bump the version in `.env` and run the same two commands again.

Everything else in `docker-compose.yml` (the backing services, ports, volumes)
stays as is. The `build:` sections are only used for local development and are
ignored once the images are pulled.

### Publishing (maintainers)

Add two repository secrets — `DOCKERHUB_USERNAME` and `DOCKERHUB_TOKEN` (an
access token with write scope). A version tag then publishes a pinned release
automatically:

```
git tag v1.2.0
git push origin v1.2.0
```

`latest` is published manually: Actions → Publish → Run workflow, from `main`.

The workflow builds both images for amd64 and pushes them. arm64 is paused
until the PHP base image `mirkohaaser/php` is published for arm64 as well.

## Moving a local setup onto a server

Nextcloud is a **read-only source of truth**. Everything NextSearch derives from
it — the search index and the preview/text blobs — can be rebuilt at any time by
re-indexing. That shapes what is worth carrying over.

Only one thing cannot be regenerated: the Postgres database. It holds the
instances (with their encrypted Nextcloud credentials), the watched folders,
the users and their folder permissions, and the saved searches. The `documents`
and `index_runs` tables are just state and rebuild themselves on the next index.

### Recommended: carry over Postgres, then re-index

1. **Keep the same `APP_KEY`.** The stored Nextcloud app passwords are encrypted
   with it. A different key on the server means the restored credentials can't be
   decrypted and have to be re-entered. Copy `APP_KEY` from the local `.env`.

2. **Dump the local database:**

   ```
   docker compose exec -T postgres pg_dump -U nextsearch -Fc nextsearch > nextsearch.dump
   ```

3. **Restore it on the server** (against the bundled or an external Postgres):

   ```
   docker compose exec -T postgres pg_restore -U nextsearch -d nextsearch --clean --if-exists < nextsearch.dump
   ```

4. **Re-index** so Meilisearch and the previews get rebuilt on the server from
   the same Nextcloud sources:

   ```
   docker compose exec app php artisan nextsearch:index --full
   ```

The index fills in the background — watch `/admin/status`. This is the robust
path: the backup is small, and the server rebuilds its own index and blobs from
the read-only source.

### Alternative: migrate the index and blobs too

If re-indexing is too slow to accept (a large archive, or Nextcloud not
reachable from the server during cutover), migrate the derived data as well:

- **Meilisearch:** create a dump on the source (`POST /dumps` on the Meili
  instance) and start the target Meilisearch with `MEILI_IMPORT_DUMP`.
- **S3/SeaweedFS:** copy the objects, e.g. `aws s3 sync` between the buckets (mind
  `AWS_ROOT` if source and target use different prefixes).

This skips the re-index but has more moving parts. Prefer the re-index path
unless you have a concrete reason not to.

### What never needs backing up

Redis holds the queue, cache and sessions — all ephemeral. A restarted or fresh
Redis loses nothing that matters: pending jobs are re-created by the next crawl,
and users simply sign in again.
