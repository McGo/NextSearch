<?php

namespace App\Jobs;

use App\Models\Document;
use App\Models\IndexRun;
use App\Services\Extraction\TextServiceNotReadyException;
use App\Services\Extraction\TikaClient;
use App\Services\Nextcloud\ReadOnlyWebDavClient;
use App\Services\Preview\PreviewRenderer;
use App\Services\Search\SearchIndex;
use App\Services\Tags\TagService;
use App\Support\DocumentDto;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Fetches a file, extracts text and metadata, renders the preview and pushes the
 * result into the search index.
 *
 * Access to Nextcloud runs exclusively through the ReadOnlyWebDavClient — the
 * file is read, never touched.
 */
class ProcessDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    /** The longest pause before a failed document is tried again, in hours. */
    private const MAX_PAUSE_HOURS = 168;

    /** The pause before a document is tried again that found no usable Tika, in minutes. */
    private const TEXT_SERVICE_PAUSE_MINUTES = 10;

    public function __construct(
        public Document $document,
        public IndexRun $run,
    ) {
        $this->onQueue('process');
    }

    public function handle(
        ReadOnlyWebDavClient $dav,
        TikaClient $tika,
        PreviewRenderer $previews,
        SearchIndex $index,
        TagService $tags,
    ): void {
        $document = $this->document->fresh(['folder.instance', 'instance']);

        // Gone, or vanished from its directory while this job waited. Indexing
        // it now would put a dead hit back into the search.
        if ($document === null || $document->isVanished()) {
            $this->run->settleJob();

            return;
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'nextsearch-');

        try {
            $tika->ensureReady();

            $dav->downloadTo($document->instance, $document->remote_path, $tempFile);

            $extraction = $tika->extract($tempFile, $document->mime_type);

            $previewKey = null;

            try {
                $previewKey = $previews->render($tempFile, $document->extension, $document->uuid);
            } catch (Throwable $e) {
                // A failed preview is no reason not to index the hit — the
                // text is what matters.
                Log::warning('Preview failed', [
                    'document' => $document->uuid,
                    'message' => $e->getMessage(),
                ]);
            }

            $textKey = $this->storeText($document->uuid, $extraction->text);

            // Written exactly once. A rebuild reprocesses everything, and
            // without this marker the automation would call it all new again.
            $firstIndex = $document->first_indexed_at === null;

            $document->forceFill([
                'text_key' => $textKey,
                'preview_key' => $previewKey,
                'page_count' => $extraction->metadata['page_count'] ?? null,
                'ocr_used' => $extraction->ocrUsed,
                'metadata' => $extraction->metadata,
                'state' => Document::STATE_INDEXED,
                'failure_reason' => null,
                'attempts' => 0,
                'retry_at' => null,
                'indexed_at' => now(),
                'first_indexed_at' => $document->first_indexed_at ?? now(),
            ])->save();

            if ($firstIndex) {
                $tags->applyAutoTags($document);
            }

            // The tags go in with the same write — no second round trip to the
            // index just to attach "Neu".
            $index->upsert(DocumentDto::fromModel($document, $extraction->text, $tags->tokensFor($document)));

            // Only the successful run decrements the run. On a failure failed()
            // takes over once all attempts are used up — otherwise the counter
            // would drop per retry.
            $this->run->settleJob();
        } catch (TextServiceNotReadyException $e) {
            $this->waitForTextService($document, $e);
        } catch (Throwable $e) {
            $this->markFailed($document, $e);

            throw $e;
        } finally {
            @unlink($tempFile);
        }
    }

    /**
     * The full text lives in object storage, not in the database. It is needed
     * when rebuilding the index, without fetching the files again.
     */
    private function storeText(string $uuid, string $text): ?string
    {
        if (trim($text) === '') {
            return null;
        }

        $key = sprintf('texts/%s.txt', $uuid);
        Storage::disk((string) config('nextsearch.preview.disk'))->put($key, $text);

        return $key;
    }

    /**
     * Not the document's fault, so it keeps its attempts and the pause does not
     * grow. One of the next crawls takes it up again; nothing is stored until
     * then, and what an earlier run indexed stays as it is.
     */
    private function waitForTextService(Document $document, TextServiceNotReadyException $e): void
    {
        Log::error('Document waits for Tika', [
            'document' => $document->uuid,
            'message' => $e->getMessage(),
        ]);

        $document->forceFill([
            'state' => Document::STATE_FAILED,
            'failure_reason' => mb_substr($e->getMessage(), 0, 500),
            'retry_at' => now()->addMinutes(self::TEXT_SERVICE_PAUSE_MINUTES),
        ])->save();

        $this->run->recordError($document->remote_path, $e->getMessage());
        $this->run->settleJob();
    }

    private function markFailed(Document $document, Throwable $e): void
    {
        $document->forceFill([
            'state' => Document::STATE_FAILED,
            'failure_reason' => mb_substr($e->getMessage(), 0, 500),
            'attempts' => $document->attempts + 1,
        ])->save();
    }

    public function failed(Throwable $e): void
    {
        Log::error('Processing failed', [
            'document' => $this->document->uuid,
            'message' => $e->getMessage(),
        ]);

        $this->postpone($e);

        $this->run->recordError($this->document->remote_path, $e->getMessage());
        $this->run->settleJob();
    }

    /**
     * Sets when the next crawl may try this document again: after one hour,
     * then two, four and so on, up to a week. Without the pause a file that
     * cannot be read would be processed on every crawl, forever.
     */
    private function postpone(Throwable $e): void
    {
        $document = $this->document->fresh();

        if ($document === null) {
            return;
        }

        // A job the worker had to kill never reached markFailed().
        if ($document->state === Document::STATE_PENDING) {
            $document->state = Document::STATE_FAILED;
            $document->failure_reason = mb_substr($e->getMessage(), 0, 500);
            $document->attempts += $this->tries;
        }

        if ($document->state !== Document::STATE_FAILED) {
            return;
        }

        $failedRuns = max(1, intdiv($document->attempts, $this->tries));
        $document->retry_at = now()->addHours(min(2 ** min($failedRuns - 1, 10), self::MAX_PAUSE_HOURS));
        $document->save();
    }
}
