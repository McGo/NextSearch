# Epic 10: Faults in indexing

> Concept: [Indexing](../concept/01-indexing.md)
> Status: **open**

## Description

Three faults came up while the concepts were written. Each was reproduced on 2026-12-17 with a temporary test that is not part of the repository. The code involved is the same in version 0.10.0.

## Tickets

### [E-10.01] A failed first crawl must not set the baseline
- **Status:** open
- **Source:** Reproduced. Nextcloud answers the first crawl of a folder with 503. The run still ends as `completed` with one error, and the folder gets its baseline and its crawl time.
- **Concept:** [When a folder is crawled](../concept/01-indexing.md#when-a-folder-is-crawled), rule in [tags.md](../tags.md#automatic-tags-neu)
- **Description:** The baseline separates existing files from new ones. If it is set although the crawl did not see the folder, the next run gives the whole stock the "New" tag. The same holds for single directories that fail during the first crawl.
- **Acceptance criteria:**
  - [ ] If the listing of a directory fails during a folder's first run, `baseline_at` stays empty.
  - [ ] After the next run without such an error the baseline is set, and none of the documents found until then carries "New".
  - [ ] A single document that cannot be processed does not hold up the baseline.
  - [ ] Tests cover all three cases.
- **Files:** `backend/app/Jobs/CrawlFolderJob.php`, `backend/app/Models/IndexRun.php`, `backend/tests/Feature/AutoTagTest.php`

### [E-10.02] Files that are no longer read leave the search
- **Status:** open
- **Source:** Reproduced. An indexed file grows beyond the size limit. The document becomes `skipped`, but its entry stays in the search index and `failure_reason` stays empty. [api.md](../api.md#making-a-new-file-findable) promises a reason for `skipped`.
- **Concept:** [States of a document](../concept/01-indexing.md#states-of-a-document)
- **Description:** The search keeps finding such a document by its old text, while opening it shows the new file. It should leave the index and say why. The document and its tags stay, so that it comes back once the file can be read again.
- **Acceptance criteria:**
  - [ ] After the next crawl of its directory, the search no longer finds a file that has become too large.
  - [ ] The same applies if its format was taken off the list and the file is crawled again after a change.
  - [ ] The admin API returns a `failure_reason` that tells size, format and empty file apart.
  - [ ] If the file shrinks below the limit, it is found again with the same uuid and tags.
- **Files:** `backend/app/Jobs/CrawlFolderJob.php`, `backend/lang/`, `backend/tests/Feature/DeltaDetectionTest.php`

### [E-10.03] Clearing a queue must not block the folder
- **Status:** open
- **Source:** Reproduced. After a queue is cleared, the run whose jobs were discarded stays `running`, and the next start returns that run instead of a new one. Only the hourly clean-up ends it, six hours after its start at the earliest.
- **Concept:** [Maintenance](../concept/01-indexing.md#maintenance)
- **Description:** The confirmation on the status page says that whatever was not processed is picked up on the next run. That only holds if there can be a next run. Clearing the whole index already closes open runs, clearing a single queue does not.
- **Acceptance criteria:**
  - [ ] After a queue is cleared, a run started right away for an affected folder is a new one.
  - [ ] Documents that were still `pending` are processed in that run.
  - [ ] The cleared run no longer shows as running on the status page.
  - [ ] A test covers the case.
- **Files:** `backend/app/Http/Controllers/Admin/QueueController.php`, `backend/tests/Feature/QueueClearTest.php`

### [E-10.04] Deleting leaves no text and no preview in storage
- **Status:** open
- **Priority:** high
- **Status note:** Not started, no branch, no merge request. Approved by Mirko on 2026-12-17.
- **Source:** Code review on 2026-12-17. `PreviewRenderer::delete()` is not called anywhere, and nothing deletes the extracted text under `texts/`.
- **Concept:** [Maintenance](../concept/01-indexing.md#maintenance)
- **Description:** Deleting a document, a folder or an instance, and clearing the index, remove the entries but leave the extracted text and the preview image in object storage. The files of existing documents stay untouched. A command removes the leftovers of the past, with a dry run that only counts.
- **Acceptance criteria:**
  - [ ] After deleting a document, a folder and an instance, neither text nor preview of them is in storage.
  - [ ] After "Clear index" neither text nor preview is in storage.
  - [ ] The files of existing documents stay.
  - [ ] A command removes text and previews that no document refers to. Its dry run only counts and changes nothing.
  - [ ] Tests cover the four deletion paths and the command.
- **Files:** `backend/app/Services/Preview/PreviewRenderer.php`, `backend/tests/Feature/`
