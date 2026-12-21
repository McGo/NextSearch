# Epic 11: Automatic dependency updates

> Status: **open**

## Description

Dependencies and base images update themselves at night, as a pull request per area that merges when the checks pass. Paused on 2026-12-21.

## Tickets

### [E-11.01] Nightly update workflow on GitHub
- **Status:** open
- **Priority:** low
- **State:** Scripts for resolving, branching and the pull request are on branch `McGo/updates-github`, the workflow itself is missing.
- **Description:** A scheduled workflow updates Composer, npm and base images, opens one pull request per area and lets it merge when all checks are green. Versions on a lock list stay where they are.
- **Acceptance criteria:**
  - [ ] A run without new versions ends green and pushes nothing.
  - [ ] A run with new versions opens a pull request that merges after green checks.
