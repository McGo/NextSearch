# Search and interface

> Concept document, status: **implemented**

## Purpose

People should find a document by what is written in it and open it without leaving NextSearch. This concept covers searching, filtering, viewing and the pages around it.

## Who finds what

Every search is limited to the folders granted to the account. The backend adds this filter itself, and nothing in the request can change it. An account without a grant gets an empty result and no query is sent. Administrators search all folders ([`DocumentSearch.php`](../../backend/app/Services/Search/DocumentSearch.php)).

The API and the MCP tools run through the same service, so they find exactly what their owner finds in the interface.

## Searching

An empty query lists everything the account may see. Otherwise the search covers file name, title, folder names in the path, full text, path and author, in this order of weight. Small typos are tolerated from five letters on ([`SearchIndex.php`](../../backend/app/Services/Search/SearchIndex.php)).

Only the beginning of very long documents is searchable, see [formats.md](../formats.md#limits).

Results can be sorted by relevance, newest, oldest, largest or name.

### Filters

| Facet | Values |
|---|---|
| Tags, My tags | shared assignments and one's own, see [tags.md](../tags.md#scope-who-sees-an-assignment) |
| Instance, Folder | origin of the document |
| Folder (path) | every folder name above the file |
| File type, Year, Size | from the file itself, the year from its last modification |
| Text recognition | whether the text was recognised from an image |

Several values of one facet widen the result, different facets narrow it. A filter for a tag that no longer exists or that the account may not see finds nothing. Ignoring it would show more than was asked for.

### Snippets

A hit shows a short passage with the matches highlighted. The passage comes from someone else's file, so it is escaped before the highlighting is added. [architecture.md](../architecture.md#match-highlighting) describes how.

### Saved searches

A search can be stored under a name, with query, filters and sort order. Saved searches belong to the account that made them and are visible to nobody else ([`SavedSearchController.php`](../../backend/app/Http/Controllers/SavedSearchController.php)).

## Viewing a document

The document page shows preview, metadata, tags and content. How the content appears depends on the format ([`DocumentController.php`](../../backend/app/Http/Controllers/DocumentController.php)):

| Format | Shown as |
|---|---|
| PDF, common image formats, plain text | the original, in the browser |
| Markdown | rendered by NextSearch, up to 2 MB |
| E-mail | sender, recipient, subject and text, up to 2 MB |
| everything else | preview image if there is one, original as download |

Originals are fetched from Nextcloud at that moment and passed through, as [architecture.md](../architecture.md#streaming-the-originals) explains. HTML and SVG files are only offered as a download.

## Pages around the search

- **Setup guide.** As long as there is nothing to search, the start page shows which step comes next: connect a Nextcloud, pick a folder, wait for the first crawl. People without the rights for it read what they are waiting for.
- **Indexing notice.** While jobs are waiting, the search page says that results are still coming in. It goes by the actual queues and not by the counters of a run ([`IndexingStatusController.php`](../../backend/app/Http/Controllers/IndexingStatusController.php)).
- **Help and changelog.** Both describe this installation and its version. What keeps itself current and what needs a hand is in [help.md](../help.md). A feature counts as finished when the help page covers it, see [CONTRIBUTING.md](../../CONTRIBUTING.md#what-to-watch-when-making-changes).

## Appearance and language

An administrator can set a site name and upload a logo. Favicon and app icons are derived from the logo, and without one NextSearch uses its own ([`BrandingService.php`](../../backend/app/Services/Directory/BrandingService.php)). Instances and folders can each have an image, which then appears on hits and filters.

The interface is available in English and German. Messages from the backend follow the language chosen in the interface. Adding a language is described in [CONTRIBUTING.md](../../CONTRIBUTING.md#translations).

NextSearch can be installed as an app on a phone or desktop. It does not work offline, on purpose: without server and Nextcloud there is nothing to show.

## Open questions

None.

## Change log

| Date | Change | Author |
|------|--------|--------|
| 2026-12-17 | Written from code and existing documentation, version 0.10.0 | specumentation |
