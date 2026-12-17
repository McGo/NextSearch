# Indexing

> Concept document, status: **implemented**

## Purpose

The search should show what is in Nextcloud now, without reading everything again each time. This concept describes what gets indexed, when that happens, and what becomes of files that change, fail or disappear. The technical data flow is in [architecture.md](../architecture.md#data-flow-during-indexing).

## Instances and folders

An administrator connects one or more Nextcloud instances, each with an address, a user and an app password. NextSearch tests the connection right after an instance is added. The same address with the same user can only be connected once ([`InstanceController.php`](../../backend/app/Http/Controllers/Admin/InstanceController.php)).

On an instance the administrator picks the folders to watch. Three rules apply ([`FolderController.php`](../../backend/app/Http/Controllers/Admin/FolderController.php)):

- The path is checked against Nextcloud before the folder is created, and it has to be a directory.
- The same path cannot be watched twice on one instance. Overlapping folders are allowed, and each then keeps its own document for a shared file.
- Path and instance are fixed afterwards. Label, interval, exclude patterns and the on/off switch can be changed.

A new label is pushed onto the documents in the index. The files are not read again for that.

Switching a folder off stops its scheduled crawls and hides its documents from everyone except administrators. Switching an instance off only stops the scheduled crawls, its documents stay searchable. Removing a folder or an instance takes its documents out of the index together with their tags. Nextcloud is never touched.

## What gets indexed

Formats, size limit and OCR are described in [formats.md](../formats.md). The crawl also passes over:

- directories named `.git`, `node_modules`, `.trashbin` or `.versions` ([`config/nextsearch.php`](../../backend/config/nextsearch.php)),
- whatever matches an exclude pattern of the folder, by name or by full path,
- empty files.

## When a folder is crawled

The scheduler checks every minute which folders are due. A folder is due when its interval has passed since the last completed run. The interval is set per folder, between one minute and one week.

An administrator can start a run at any time, for the whole folder or, through the admin API, for a single directory. There is at most one run per folder:

- A request for the whole folder during a run returns the run that is already going.
- A request for a directory is added to that run, because the crawl may have passed the place already.

A run over one directory neither counts as a crawl of the folder nor sets the baseline for the ["New" tag](../tags.md#automatic-tags-neu) ([`IndexRunner.php`](../../backend/app/Services/Indexing/IndexRunner.php)).

Without further options a run only processes what is new or changed, judged by ETag and size. A full run processes every file.

## States of a document

| State | Meaning |
|---|---|
| `pending` | found, waiting for its text |
| `indexed` | text extracted and in the search index |
| `failed` | could not be processed, reason stored with the document |
| `skipped` | known earlier, but by now too large, empty or of a format that is not read |

A changed file goes back to `pending`. Its old text stays searchable until the new one is ready, and also if processing the new content fails.

A failed preview image does not stop a document from being indexed.

### Failures

One processing job is tried three times. If all attempts fail, the document pauses for an hour, after the next failed run for two, and so on up to a week. A changed file or a full run ends the pause ([`ProcessDocumentJob.php`](../../backend/app/Jobs/ProcessDocumentJob.php)).

If the text service is missing or not set up as expected, that is not held against the document. It uses up none of its attempts and is due again after ten minutes. How NextSearch notices is described in [architecture.md](../architecture.md#text-extraction).

## Identity

A document is the Nextcloud file and not its path. What happens on a rename or a move, also between watched folders, is described in [architecture.md](../architecture.md#identity). Two consequences matter to users:

- The link to a document and its tags survive. Whoever may read the new folder sees the document from then on, as [permissions.md](../permissions.md#what-this-means-in-practice) explains.
- A file that is gone leaves the search with the next crawl of its directory. The document waits as vanished for 30 days by default (`INDEX_VANISHED_RETENTION_DAYS`) and comes back with its tags if the file reappears elsewhere on the same instance. After that it is deleted.

## Maintenance

Administrators have three tools on the status page ([`IndexController.php`](../../backend/app/Http/Controllers/Admin/IndexController.php), [`QueueController.php`](../../backend/app/Http/Controllers/Admin/QueueController.php)):

| Action | Effect | Tags |
|---|---|---|
| Rebuild index | empties the index and starts a full run for every folder that is switched on | stay |
| Clear index | empties the index and deletes all document records, the next crawl starts from nothing | assignments are lost |
| Clear a queue | discards the waiting crawl or processing jobs | stay |

Search hits without a matching record are removed when someone opens them, and once a day for the rest ([`ReconcileCommand.php`](../../backend/app/Console/Commands/ReconcileCommand.php)).

## Open questions

- [ ] **Runs longer than six hours.** An hourly task marks every run as failed six hours after its start, whether or not it is still working ([`IndexRunner.php`](../../backend/app/Services/Indexing/IndexRunner.php)). The next run then starts alongside the remaining jobs and queues everything that is still `pending` a second time. A large first crawl with OCR can take that long. Found by reading the code, not tried out. Suggestion: judge a run by its last progress instead of its start.
- [ ] **Files that were never indexed.** [formats.md](../formats.md) says a file outside the list is recorded as `skipped`. The code only counts it in the run and creates no document, so the admin API answers `404` for it, which [api.md](../api.md#making-a-new-file-findable) explains as "the crawl has not reached the file yet". Suggestion: correct both documents.
- [ ] **Password-protected files.** According to [formats.md](../formats.md#limits) they end up as `failed`. In the code, Tika's answer for an encrypted file counts as "no text", so the file is indexed without text and can be found by its name ([`TikaClient.php`](../../backend/app/Services/Extraction/TikaClient.php)). Suggestion: keep the behaviour and correct the document.
- [ ] **Preview of CSV files.** [formats.md](../formats.md#default-set) promises one, but `csv` is missing from `preview.renderable` in [`config/nextsearch.php`](../../backend/config/nextsearch.php). Suggestion: correct the document.

Three faults that were reproduced have tickets in [Epic 10](../epics/epic-10-indexing-faults.md).

## Change log

| Date | Change | Author |
|------|--------|--------|
| 2026-12-17 | Written from code and existing documentation, version 0.10.0 | specumentation |
