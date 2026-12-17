# Epic 03: Tags and HTTP API

> Concepts: [tags.md](../tags.md), [api.md](../api.md)
> Status: **done** (2026-08-13)
> Added on 2026-12-17 from git history and changelog. Acceptance criteria were not documented.

## Description

Version [0.3.0](../../CHANGELOG.md#030--2026-08-13): people can mark documents, by hand or from a script.

## Tickets

### [E-03.01] Tags with scopes
- **Status:** done (2026-08-13)
- **Concept:** [tags.md](../tags.md#two-kinds-of-tag)
- **Result:** Administrators maintain a shared vocabulary, everyone can have private tags. Each tag determines who sees its assignments and who may set it. Rebuilding the index keeps them.
- **Commits:** `3310ce3`, `6692ef2`

### [E-03.02] The tag that sets itself
- **Status:** done (2026-08-13)
- **Concept:** [tags.md](../tags.md#automatic-tags-neu)
- **Result:** Newly found documents carry "New" for a set time. The first crawl of a folder and a rebuild do not trigger it.
- **Commits:** `3310ce3`

### [E-03.03] API with personal keys
- **Status:** done (2026-08-13)
- **Concept:** [api.md](../api.md), [Personal keys](../concept/03-accounts-and-access.md#personal-keys)
- **Result:** Search and tags under `/api/v1`, with a call for up to 500 documents at once and an OpenAPI file. Since 0.6.0 a test compares the file with the routes.
- **Commits:** `3310ce3`, `3e3c68f`, `754ad1a`
