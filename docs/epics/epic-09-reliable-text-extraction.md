# Epic 09: Reliable text extraction

> Concepts: [Failures](../concept/01-indexing.md#failures), [architecture.md](../architecture.md#text-extraction)
> Status: **done** (2026-12-17)
> Added on 2026-12-17 from git history and changelog. Acceptance criteria were not documented.

## Description

Versions 0.9.1, 0.9.2 and 0.10.0: large scans, unreadable files and a wrongly configured text service no longer cause lasting damage.

## Tickets

### [E-09.01] Tika cleans up after itself
- **Status:** done (2026-12-14)
- **Concept:** [architecture.md](../architecture.md#text-extraction)
- **Result:** Temporary files of aborted extractions are removed and no longer fill the disk.
- **Commits:** `d0d9f8a`

### [E-09.02] Large scans and repeated failures
- **Status:** done (2026-12-15)
- **Concept:** [Failures](../concept/01-indexing.md#failures)
- **Result:** Extraction may take up to 15 minutes by default, and no second worker picks up the same document meanwhile. Documents that keep failing pause for longer each time.
- **Commits:** `092a485`, `5faa09c`

### [E-09.03] Tika 4 and language detection
- **Status:** done (2026-12-17)
- **Concept:** [architecture.md](../architecture.md#text-extraction)
- **Result:** Tika has to read a known file correctly before it gets a document. NextSearch detects the language of a text itself, offline. See [pull request 1](https://github.com/McGo/NextSearch/pull/1).
- **Commits:** `7673ffa`
