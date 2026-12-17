# Epic 01: First release

> Concepts: [Indexing](../concept/01-indexing.md), [Search and interface](../concept/02-search-and-interface.md), [Accounts and access](../concept/03-accounts-and-access.md)
> Status: **done** (2026-07-24)
> Added on 2026-12-17 from git history and changelog. Acceptance criteria were not documented.

## Description

The first public version, [0.1.0](../../CHANGELOG.md#010--2026-07-24): full-text search over Nextcloud folders, started with one `docker compose up`.

## Tickets

### [E-01.01] Indexing from Nextcloud
- **Status:** done (2026-07-24)
- **Concept:** [Indexing](../concept/01-indexing.md)
- **Result:** Read-only access, crawls that only process changes, text extraction with OCR, preview images. The status page explains the steps and can clear a queue.
- **Commits:** `97fc71e`, `d68e934`, `bd9cdfe`

### [E-01.02] Search with filters and own permissions
- **Status:** done (2026-07-24)
- **Concept:** [Who finds what](../concept/02-search-and-interface.md#who-finds-what), [Filters](../concept/02-search-and-interface.md#filters)
- **Result:** Full-text search limited to granted folders, with filters including the folder names in the path, and saved searches.
- **Commits:** `97fc71e`, `ad61c77`, `f0d917c`, `d041f79`

### [E-01.03] Viewing documents
- **Status:** done (2026-07-24)
- **Concept:** [Viewing a document](../concept/02-search-and-interface.md#viewing-a-document)
- **Result:** Originals open in the browser, Markdown and e-mails are rendered by NextSearch.
- **Commits:** `97fc71e`, `7e26a5d`

### [E-01.04] Appearance, languages and app
- **Status:** done (2026-07-24)
- **Concept:** [Appearance and language](../concept/02-search-and-interface.md#appearance-and-language)
- **Result:** English and German, own logo and site name, images for instances and folders, a layout for small screens and installation as an app.
- **Commits:** `77d9aa6`, `9750d89`, `12cddba`, `9a6f167`, `8c04826`, `ed11716`

### [E-01.05] Deployment from published images
- **Status:** done (2026-07-24)
- **Concept:** [hosting.md](../hosting.md)
- **Result:** Postgres, Redis and S3 can be external. Version tags publish the images to Docker Hub, `latest` is published by hand.
- **Commits:** `e371790`, `528988f`, `d8a3b85`, `c34fb45`
