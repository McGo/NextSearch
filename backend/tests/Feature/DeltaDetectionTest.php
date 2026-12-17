<?php

namespace Tests\Feature;

use App\Jobs\CrawlFolderJob;
use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use App\Models\IndexRun;
use App\Models\NextcloudInstance;
use App\Models\WatchedFolder;
use App\Services\Nextcloud\PropfindParser;
use App\Services\Nextcloud\ReadOnlyWebDavClient;
use App\Services\Search\SearchIndex;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * Unchanged files must not trigger a processing job — otherwise every run
 * would send the whole corpus through Tika again.
 */
class DeltaDetectionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_unchanged_file_is_recognised_by_etag_and_size(): void
    {
        $document = Document::factory()->make(['etag' => 'abc', 'size' => 100]);

        $this->assertTrue($document->matchesRemote('abc', 100));
        $this->assertFalse($document->matchesRemote('xyz', 100), 'Neue ETag muss neu verarbeitet werden.');
        $this->assertFalse($document->matchesRemote('abc', 200), 'A different size must be reprocessed.');
        $this->assertFalse($document->matchesRemote(null, 100), 'Ohne ETag bleibt nur neu verarbeiten.');
    }

    #[Test]
    public function a_document_that_previously_failed_is_retried(): void
    {
        $document = Document::factory()->make([
            'etag' => 'abc',
            'size' => 100,
            'state' => Document::STATE_FAILED,
        ]);

        $this->assertFalse($document->matchesRemote('abc', 100));
    }

    #[Test]
    public function a_failed_document_waits_until_it_is_due(): void
    {
        $this->assertSame(0, $this->crawlFailedDocument('anders', now()->addHour()), 'Not due yet.');
        $this->assertSame(1, $this->crawlFailedDocument('anders', now()->subMinute()), 'Due again.');
        $this->assertSame(1, $this->crawlFailedDocument('anders', null), 'Failed before the pause existed.');
        $this->assertSame(1, $this->crawlFailedDocument('vorher', now()->addHour()), 'The file changed.');
        $this->assertSame(1, $this->crawlFailedDocument('anders', now()->addHour(), full: true), 'A full run takes everything.');
    }

    #[Test]
    public function the_count_starts_over_only_when_the_file_changed(): void
    {
        $this->crawlFailedDocument('anders', now()->subMinute());
        $this->assertSame(6, Document::query()->firstWhere('oc_file_id', '2')->attempts);

        $this->crawlFailedDocument('vorher', now()->subMinute());
        $this->assertSame(0, Document::query()->firstWhere('oc_file_id', '2')->attempts);
    }

    #[Test]
    public function the_pause_grows_with_every_failed_run_up_to_a_week(): void
    {
        $this->freezeSecond();

        $folder = $this->folder();

        foreach ([3 => 1, 6 => 2, 9 => 4, 24 => 128, 27 => 168, 477 => 168] as $attempts => $hours) {
            $document = Document::factory()->for($folder, 'folder')->create([
                'state' => Document::STATE_FAILED,
                'attempts' => $attempts,
            ]);

            (new ProcessDocumentJob($document, $this->runFor($folder)))->failed(new RuntimeException('kaputt'));

            $this->assertEquals(now()->addHours($hours), $document->refresh()->retry_at, "{$attempts} attempts");
        }
    }

    #[Test]
    public function a_job_killed_by_the_worker_leaves_a_failed_document(): void
    {
        $folder = $this->folder();
        $document = Document::factory()->for($folder, 'folder')->create(['state' => Document::STATE_PENDING]);

        (new ProcessDocumentJob($document, $this->runFor($folder)))->failed(new RuntimeException('timed out'));

        $document->refresh();
        $this->assertSame(Document::STATE_FAILED, $document->state);
        $this->assertSame('timed out', $document->failure_reason);
        $this->assertTrue($document->retry_at->isFuture());
    }

    #[Test]
    public function without_a_usable_tika_a_document_waits_and_keeps_what_it_has(): void
    {
        $this->freezeSecond();
        Http::fake(['*' => Http::response('', 404)]);

        $folder = $this->folder();
        $run = $this->runFor($folder);
        $document = Document::factory()->for($folder, 'folder')->create([
            'state' => Document::STATE_PENDING,
            'attempts' => 2,
            'text_key' => 'texts/alt.txt',
            'metadata' => ['language' => 'de'],
        ]);

        // Neither the file nor the index is touched.
        $this->mock(ReadOnlyWebDavClient::class)->shouldNotReceive('downloadTo');
        $this->mock(SearchIndex::class)->shouldNotReceive('upsert');

        $this->app->call([new ProcessDocumentJob($document, $run), 'handle']);

        $document->refresh();
        $this->assertSame(Document::STATE_FAILED, $document->state);
        $this->assertStringContainsString('NextSearch needs Tika 4', $document->failure_reason);
        $this->assertSame(2, $document->attempts);
        $this->assertEquals(now()->addMinutes(10), $document->retry_at);
        $this->assertSame('texts/alt.txt', $document->text_key);
        $this->assertSame(['language' => 'de'], $document->metadata);

        $run->refresh();
        $this->assertSame(1, $run->files_failed);
        $this->assertSame(IndexRun::STATE_COMPLETED, $run->state);
    }

    #[Test]
    public function a_crawl_skips_unchanged_files_and_queues_only_the_changed_one(): void
    {
        Bus::fake([ProcessDocumentJob::class]);

        $folder = $this->folder();
        $run = $this->runFor($folder);

        $unchanged = Document::factory()->for($folder, 'folder')->create([
            'nextcloud_instance_id' => $folder->nextcloud_instance_id,
            'remote_path' => 'Akten/alt.pdf',
            'path_hash' => Document::hashPath('Akten/alt.pdf'),
            'etag' => 'gleich',
            'size' => 1000,
            'state' => Document::STATE_INDEXED,
        ]);

        $changed = Document::factory()->for($folder, 'folder')->create([
            'nextcloud_instance_id' => $folder->nextcloud_instance_id,
            'remote_path' => 'Akten/neu.pdf',
            'path_hash' => Document::hashPath('Akten/neu.pdf'),
            'etag' => 'alt',
            'size' => 1000,
            'state' => Document::STATE_INDEXED,
        ]);

        $this->runCrawl($folder, $run, $this->multistatus());

        Bus::assertDispatchedTimes(ProcessDocumentJob::class, 1);
        Bus::assertDispatched(
            ProcessDocumentJob::class,
            fn (ProcessDocumentJob $job) => $job->document->is($changed),
        );

        $this->assertSame(2, $run->refresh()->files_seen);
        $this->assertSame(1, $run->files_skipped);
        $this->assertSame(1, $run->files_updated);
        $this->assertSame(Document::STATE_INDEXED, $unchanged->refresh()->state);
    }

    #[Test]
    public function files_that_vanished_remotely_leave_the_index_and_wait_as_vanished(): void
    {
        Bus::fake([ProcessDocumentJob::class]);

        $folder = $this->folder();
        $run = $this->runFor($folder);

        $gone = Document::factory()->for($folder, 'folder')->create([
            'nextcloud_instance_id' => $folder->nextcloud_instance_id,
            'remote_path' => 'Akten/geloescht.pdf',
            'path_hash' => Document::hashPath('Akten/geloescht.pdf'),
        ]);

        $index = Mockery::mock(SearchIndex::class);
        $index->shouldReceive('forget')->once()->with([$gone->uuid]);
        $this->app->instance(SearchIndex::class, $index);

        $this->runCrawl($folder, $run, $this->multistatus(), $index);

        // Out of sight, but kept: the file may turn up elsewhere under its
        // file id. nextsearch:purge-vanished deletes it later.
        $this->assertNull(Document::query()->find($gone->id));
        $this->assertNotNull(Document::query()->withVanished()->find($gone->id)?->vanished_at);
        $this->assertSame(1, $run->refresh()->files_removed);
    }

    /**
     * Crawls a folder in which neu.pdf (remote ETag "anders") has failed
     * before. Returns how many documents were queued for it.
     */
    private function crawlFailedDocument(string $knownEtag, ?CarbonInterface $retryAt, bool $full = false): int
    {
        Bus::fake([ProcessDocumentJob::class]);

        Document::query()->delete();
        $folder = WatchedFolder::query()->first() ?? $this->folder();
        $document = Document::factory()->for($folder, 'folder')->create([
            'remote_path' => 'Akten/neu.pdf',
            'path_hash' => Document::hashPath('Akten/neu.pdf'),
            'oc_file_id' => '2',
            'etag' => $knownEtag,
            'size' => 1000,
            'state' => Document::STATE_FAILED,
            'attempts' => 6,
            'retry_at' => $retryAt,
        ]);

        $this->runCrawl($folder, $this->runFor($folder), $this->multistatus(), full: $full);

        return Bus::dispatched(
            ProcessDocumentJob::class,
            fn (ProcessDocumentJob $job) => $job->document->is($document),
        )->count();
    }

    /**
     * Username and base URL must match the href values in the test document —
     * otherwise the parser won't strip the path prefix.
     */
    private function folder(): WatchedFolder
    {
        return WatchedFolder::factory()
            ->for(
                NextcloudInstance::factory()->create([
                    'base_url' => 'https://cloud.example',
                    'username' => 'indexer',
                ]),
                'instance',
            )
            ->create(['remote_path' => 'Akten']);
    }

    private function runFor(WatchedFolder $folder): IndexRun
    {
        return $folder->runs()->create([
            'state' => IndexRun::STATE_RUNNING,
            'trigger' => 'test',
            'started_at' => CarbonImmutable::now(),
            'pending_jobs' => 1,
        ]);
    }

    private function runCrawl(
        WatchedFolder $folder,
        IndexRun $run,
        string $xml,
        ?SearchIndex $index = null,
        bool $full = false,
    ): void {
        $dav = new ReadOnlyWebDavClient(
            new PropfindParser,
            new MockHandler([new Response(207, [], $xml)]),
        );

        $index ??= Mockery::mock(SearchIndex::class)->shouldIgnoreMissing();

        (new CrawlFolderJob($folder, $run, full: $full))->handle($dav, $index);
    }

    private function multistatus(): string
    {
        return <<<'XML'
            <?xml version="1.0"?>
            <d:multistatus xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns">
              <d:response>
                <d:href>/remote.php/dav/files/indexer/Akten/</d:href>
                <d:propstat>
                  <d:prop><d:resourcetype><d:collection/></d:resourcetype></d:prop>
                  <d:status>HTTP/1.1 200 OK</d:status>
                </d:propstat>
              </d:response>
              <d:response>
                <d:href>/remote.php/dav/files/indexer/Akten/alt.pdf</d:href>
                <d:propstat>
                  <d:prop>
                    <d:getetag>"gleich"</d:getetag>
                    <d:getcontentlength>1000</d:getcontentlength>
                    <d:getcontenttype>application/pdf</d:getcontenttype>
                    <d:resourcetype/>
                    <oc:fileid>1</oc:fileid>
                  </d:prop>
                  <d:status>HTTP/1.1 200 OK</d:status>
                </d:propstat>
              </d:response>
              <d:response>
                <d:href>/remote.php/dav/files/indexer/Akten/neu.pdf</d:href>
                <d:propstat>
                  <d:prop>
                    <d:getetag>"anders"</d:getetag>
                    <d:getcontentlength>1000</d:getcontentlength>
                    <d:getcontenttype>application/pdf</d:getcontenttype>
                    <d:resourcetype/>
                    <oc:fileid>2</oc:fileid>
                  </d:prop>
                  <d:status>HTTP/1.1 200 OK</d:status>
                </d:propstat>
              </d:response>
            </d:multistatus>
            XML;
    }
}
