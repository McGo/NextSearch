# Epic 07: Documents follow their file

> Concepts: [Identity](../concept/01-indexing.md#identity)
> Status: **done** (2026-10-16)
> Added on 2026-12-17 from git history and changelog. Acceptance criteria were not documented.

## Description

Version [0.8.0](../../CHANGELOG.md#080--2026-10-16): documents are tied to the Nextcloud file id.

## Tickets

### [E-07.01] Link and tags survive a move
- **Status:** done (2026-10-16)
- **Concept:** [architecture.md](../architecture.md#identity)
- **Result:** A renamed or moved file keeps its document, also between watched folders. If the content is the same, nothing is extracted again.
- **Commits:** `030d62a`

### [E-07.02] Vanished files wait before deletion
- **Status:** done (2026-10-16)
- **Concept:** [Identity](../concept/01-indexing.md#identity)
- **Result:** A file that is gone leaves the search at once, its document is kept for 30 days by default. A move therefore works in whatever order the folders are crawled.
- **Commits:** `030d62a`
