# Epic 04: MCP server

> Concepts: [mcp.md](../mcp.md), [MCP connections](../concept/03-accounts-and-access.md#mcp-connections)
> Status: **done** (2026-08-23)
> Added on 2026-12-17 from git history and changelog. Acceptance criteria were not documented.

## Description

Version [0.4.0](../../CHANGELOG.md#040--2026-08-23): assistants can search and tag with the rights of the person who connected them.

## Tickets

### [E-04.01] Four tools for assistants
- **Status:** done (2026-08-23)
- **Concept:** [mcp.md](../mcp.md#the-tools)
- **Result:** Search, read metadata, list tags, set tags. The tools use the same services as the interface.
- **Commits:** `f0f59fe`

### [E-04.02] Connecting through the browser
- **Status:** done (2026-08-23)
- **Concept:** [mcp.md](../mcp.md#how-the-browser-flow-runs)
- **Result:** Clients register themselves and fetch their access through a consent page. Setting tags is a separate permission, and connections can be cut in the user settings.
- **Commits:** `f0f59fe`
