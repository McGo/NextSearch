# Epic 06: Admin API and account lifecycle

> Concepts: [api.md](../api.md#the-admin-api), [Life of an account](../concept/03-accounts-and-access.md#life-of-an-account)
> Status: **done** (2026-10-16)
> Added on 2026-12-17 from git history and changelog. Acceptance criteria were not documented.

## Description

Version [0.7.0](../../CHANGELOG.md#070--2026-10-16): another system can manage accounts, folders and grants.

## Tickets

### [E-06.01] Admin API
- **Status:** done (2026-10-16)
- **Concept:** [api.md](../api.md#the-admin-api)
- **Result:** Accounts, folders and grants can be managed under `/api/v1/admin`, a single directory can be crawled at once, and a document can be looked up by its path. It takes a key with the admin flag.
- **Commits:** `f30f09a`

### [E-06.02] Invitations and disabled accounts
- **Status:** done (2026-10-16)
- **Concept:** [Life of an account](../concept/03-accounts-and-access.md#life-of-an-account)
- **Result:** New accounts get a link to set their password. Accounts can be disabled without losing anything.
- **Commits:** `f30f09a`
