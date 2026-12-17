# NextSearch: project overview

> Entry point for the project documentation.
> Managed by [specumentation](https://github.com/McGo/claude-code-specumentation).

## Project description

NextSearch makes the contents of selected Nextcloud folders searchable. It reads the files, extracts their text (with OCR where there is no text layer), and offers the result through a web interface, an HTTP API and an MCP server. Whoever searches needs an account in NextSearch and none in Nextcloud.

Nextcloud stays the source of truth. NextSearch only reads from it and keeps derived data: text, preview images, the search index. What people add in NextSearch itself, such as tags, grants and saved searches, exists nowhere else.

The [README](../../README.md) covers features, quick start and operation.

## Users and roles

| Role | How they get in | What they may do |
|---|---|---|
| User | browser sign-in | search and open documents in granted folders, keep private tags and saved searches, create personal API keys, connect MCP clients |
| Administrator | browser sign-in | everything above in all folders, plus instances, folders, accounts, the shared tag vocabulary, branding and index maintenance |
| Script or assistant | personal API key or OAuth token | a subset of what its owner may do |
| Other system | API key with the admin flag | manage accounts, folders and grants, start crawls |
| Operator | shell and `.env` | install, configure, update, run the `nextsearch:*` commands |

Details are in [Accounts and access](03-accounts-and-access.md).

## Concept index

| # | Concept | Status | Last updated |
|---|---------|--------|--------------|
| 01 | [Indexing](01-indexing.md) | implemented | 2026-12-17 |
| 02 | [Search and interface](02-search-and-interface.md) | implemented | 2026-12-17 |
| 03 | [Accounts and access](03-accounts-and-access.md) | implemented | 2026-12-17 |

Finished and open work is listed under [Epics](../epics/README.md).

Some rules already have a home in the handbooks. The concepts link to them instead of repeating them:

| Document | Holds |
|---|---|
| [permissions.md](../permissions.md) | who sees what, and how that differs from Nextcloud |
| [tags.md](../tags.md) | kinds of tags, scopes, the automatic "New" tag |
| [formats.md](../formats.md) | file formats, limits, OCR |
| [architecture.md](../architecture.md) | services, data flow, data model |
| [api.md](../api.md) and [openapi.yaml](../api/openapi.yaml) | the HTTP API, including the admin API |
| [mcp.md](../mcp.md) | the MCP server, its tools and the OAuth flow |
| [help.md](../help.md) | upkeep of the help page, the screenshots and the changelog in the app |
| [hosting.md](../hosting.md) and [unraid.md](../unraid.md) | installation and operation |

## Architecture decisions

- **Access to Nextcloud is read-only, enforced in code.** Every request goes through one client that refuses anything but reading methods. See [permissions.md](../permissions.md#what-nextsearch-never-does).
- **NextSearch has its own permission model.** It does not mirror Nextcloud's. The reasoning is in [permissions.md](../permissions.md#the-one-sentence-that-matters).
- **The browser never talks to the search engine.** The backend sets the folder filter on every query. See [Who finds what](02-search-and-interface.md#who-finds-what).
- **A document is the Nextcloud file, identified by its file id.** Links and tags therefore survive renames and moves. See [Identity](01-indexing.md#identity).
- **The database holds the truth about tags, the index mirrors it.** See [tags.md](../tags.md#in-the-search-index).
- **Interface, API and MCP share the same services.** A rule such as "who may assign this tag" exists once and holds on every route. See [architecture.md](../architecture.md#mcp).
- **One origin.** Only the web container is published. It forwards the API internally, so session cookies work without further setup. See [architecture.md](../architecture.md#overview).
- **No mail.** Invitation links go back to whoever created the account. See [Invitations](03-accounts-and-access.md#invitations).

## Open questions

- [ ] **What a backup has to contain.** [hosting.md](../hosting.md#moving-a-local-setup-onto-a-server) says only the Postgres database cannot be regenerated. Uploaded logos and the images of instances and folders live in object storage and cannot be rebuilt from Nextcloud either, as the [MinIO section](../hosting.md#moving-from-minio-to-seaweedfs) of the same file states. Suggestion: name them in the backup section.
- [ ] **Queues in the documentation.** [architecture.md](../architecture.md#queues) lists `crawl`, `process` and `preview`. The worker serves `crawl`, `default` and `process` ([`entrypoint.sh`](../../docker/app/entrypoint.sh)). Previews are rendered inside the processing job, and nothing is ever sent to a `preview` queue, though `nextsearch:status` still prints it. Suggestion: correct the document and the command.

Questions about a single area are in its concept.

## Glossary

| Term | Definition |
|------|-----------|
| Installation | One running NextSearch with its own accounts, index and tags |
| Instance | A connected Nextcloud, with address, user and app password |
| Watched folder | A folder on an instance that NextSearch crawls, including its subfolders. Grants are given per watched folder |
| Grant | Permission for an account to search a watched folder. Some texts call it a share |
| Crawl | Walking through a watched folder and comparing it with the known state |
| Run | One crawl with its counters and errors (`index_runs`) |
| Full run | A run that processes every file again, changed or not |
| Baseline | The moment a folder's first run ended. Files found later count as new |
| Document | What NextSearch knows about one Nextcloud file |
| Vanished | State of a document whose file is gone from its place and has not turned up elsewhere |
| Facet | A filter in the result list, such as year or file type |
| Instance tag | A tag of the shared vocabulary, maintained by administrators. Despite the name it belongs to the installation and not to a connected Nextcloud |
| Private tag | A tag that belongs to one account |
| Scope | For tags: who sees an assignment. For MCP connections: what the client may do |
