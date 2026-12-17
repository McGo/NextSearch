# Epic 02: Everyday operation

> Concepts: [Indexing](../concept/01-indexing.md), [Accounts and access](../concept/03-accounts-and-access.md), [hosting.md](../hosting.md)
> Status: **done** (2026-07-28)
> Added on 2026-12-17 from git history and changelog. Acceptance criteria were not documented.

## Description

Versions 0.2.0 to 0.2.6, right after the first release: what daily use and different kinds of installation needed.

## Tickets

### [E-02.01] Navigation and user settings
- **Status:** done (2026-07-28)
- **Concept:** [Search and interface](../concept/02-search-and-interface.md)
- **Result:** Administration moved into the user menu, small screens got a navigation bar at the bottom, and personal settings have a page of their own. Going back from a document keeps the search.
- **Commits:** `a21f1e4`, `0766c84`

### [E-02.02] Index maintenance
- **Status:** done (2026-07-25)
- **Concept:** [Maintenance](../concept/01-indexing.md#maintenance)
- **Result:** The index can be cleared or rebuilt from the status page. Search hits without a record disappear by themselves.
- **Commits:** `f67c3cb`, `0753969`

### [E-02.03] Highly available Redis
- **Status:** done (2026-07-26)
- **Concept:** [hosting.md](../hosting.md#highly-available-redis-sentinel)
- **Result:** Queue, cache and sessions can run against Redis Sentinel.
- **Commits:** `322ee03`, `943b3a8`, `6ebf7b0`

### [E-02.04] Two-factor authentication
- **Status:** done (2026-07-27)
- **Concept:** [Signing in](../concept/03-accounts-and-access.md#signing-in)
- **Result:** Everyone can protect their account with an authenticator app and recovery codes.
- **Commits:** `bd0429a`

### [E-02.05] Single container for small installations
- **Status:** done (2026-07-27)
- **Concept:** [unraid.md](../unraid.md)
- **Result:** The role `all` runs web server, worker and scheduler in one container. A guide describes the setup on Unraid.
- **Commits:** `d5ac1eb`, `5e9bc54`

### [E-02.06] Logo of its own
- **Status:** done (2026-07-27)
- **Concept:** [Appearance and language](../concept/02-search-and-interface.md#appearance-and-language)
- **Result:** NextSearch ships with a logo, used until an administrator uploads another.
- **Commits:** `77ea5d5`
