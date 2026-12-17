<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocumentJob;
use App\Models\Document;
use App\Models\IndexRun;
use App\Services\Extraction\TextServiceNotReadyException;
use App\Services\Extraction\TikaClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeTika;
use Tests\TestCase;

/**
 * Tika runs in its own container; here we only check that the client makes the
 * right requests and interprets the responses correctly.
 */
class ExtractionTest extends TestCase
{
    #[Test]
    public function a_pdf_with_a_text_layer_is_extracted_without_ocr(): void
    {
        FakeTika::fake([
            'text/json' => ['dc:title' => 'Rechnung', 'xmpTPg:NPages' => '3'],
            'text/text' => str_repeat('Rechnung über Dachziegel. ', 20),
        ]);

        $result = $this->client()->extract($this->fileWith('irgendwas'), 'application/pdf');

        $this->assertFalse($result->ocrUsed);
        $this->assertStringContainsString('Dachziegel', $result->text);
        $this->assertSame('Rechnung', $result->metadata['title']);
        $this->assertSame(3, $result->metadata['page_count']);

        // Exactly two requests: metadata and text. No second text pass.
        $this->assertSame(['text/json', 'text/text'], FakeTika::documentRequests());
    }

    #[Test]
    public function a_pdf_without_a_text_layer_goes_through_ocr(): void
    {
        FakeTika::fake([
            'text/json' => ['dc:title' => 'Scan'],
            'text/text' => '   ',
            'ocr/text' => 'Lieferschein LS-2019-0815',
        ]);

        $result = $this->client()->extract($this->fileWith('scan'), 'application/pdf');

        $this->assertTrue($result->ocrUsed);
        $this->assertSame('Lieferschein LS-2019-0815', $result->text);
        $this->assertSame(['text/json', 'text/text', 'ocr/text'], FakeTika::documentRequests());
    }

    #[Test]
    public function ocr_stays_off_when_it_is_disabled(): void
    {
        config(['nextsearch.tika.ocr.enabled' => false]);
        FakeTika::fake();

        $result = $this->client()->extract($this->fileWith('scan'), 'application/pdf');

        $this->assertFalse($result->ocrUsed);
        $this->assertTrue($result->isEmpty());
        $this->assertSame(['text/json', 'text/text'], FakeTika::documentRequests());
    }

    #[Test]
    public function an_unknown_format_yields_empty_text_instead_of_an_error(): void
    {
        foreach ([204, 415, 422] as $status) {
            FakeTika::fake([
                'text/json' => $status,
                'text/text' => $status,
            ]);

            $result = $this->client()->extract($this->fileWith('binaer'), 'application/x-fremd');

            $this->assertTrue($result->isEmpty());
            $this->assertSame([], $result->metadata);
        }
    }

    #[Test]
    public function metadata_tika_failed_to_deliver_is_an_error(): void
    {
        FakeTika::fake(['text/json' => 503, 'text/text' => 'Text']);

        $this->expectExceptionMessage('Tika responded with 503');

        $this->client()->extract($this->fileWith('mail'), 'message/rfc822');
    }

    #[Test]
    public function sender_and_recipient_of_an_email_are_kept(): void
    {
        FakeTika::fake(['text/json' => [
            'dc:title' => 'Dachziegel',
            'dc:creator' => 'Jemand anders',
            'message:from' => 'Jürgen Müller <jm@example.org>',
            'message:to' => ['anna@example.org', 'zwei@example.org'],
            'dcterms:created' => '2026-12-15T09:11:12Z',
        ]]);

        $metadata = $this->client()->extract($this->fileWith('mail'), 'message/rfc822')->metadata;

        $this->assertSame('Jürgen Müller <jm@example.org>', $metadata['mail_from']);
        $this->assertSame('anna@example.org', $metadata['mail_to']);
        $this->assertSame('Dachziegel', $metadata['mail_subject']);
        $this->assertSame('2026-12-15T09:11:12Z', $metadata['mail_date']);
    }

    #[Test]
    public function layout_whitespace_is_collapsed_before_indexing(): void
    {
        FakeTika::fake(['text/text' => "  Zeile eins   mit    Abstand\r\n\n\n\n\nZeile zwei  \n\n"]);

        $result = $this->client()->extract($this->fileWith('x'), 'text/plain');

        $this->assertSame("Zeile eins mit Abstand\n\nZeile zwei", $result->text);
    }

    #[Test]
    public function the_language_the_file_states_wins_over_the_detected_one(): void
    {
        $german = str_repeat('Bitte prüfen Sie die beigefügte Aufstellung. ', 5);

        FakeTika::fake(['text/json' => ['dc:language' => 'en-US'], 'text/text' => $german]);
        $this->assertSame('en-US', $this->client()->extract($this->fileWith('x'), 'text/plain')->metadata['language']);
    }

    #[Test]
    public function without_a_statement_the_text_tells_the_language(): void
    {
        FakeTika::fake([
            'text/json' => ['dc:title' => 'Scan'],
            'ocr/text' => str_repeat('Bitte prüfen Sie die beigefügte Aufstellung. ', 5),
        ]);

        $this->assertSame('de', $this->client()->extract($this->fileWith('x'), 'application/pdf')->metadata['language']);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function unsuitableTikas(): array
    {
        return [
            'Tika 3, which has no presets' => [['text/text' => 404]],
            'Markdown in the text' => [['text/text' => 'NextSearch \\*probe\\*']],
            'a text preset that runs OCR' => [['text/text' => "NextSearch *probe*\n\nGrün & Söhne größer"]],
            'no metadata' => [['text/json' => []]],
            'OCR in English only' => [['ocr/text' => 'Grin & S6hne gréBer']],
            'no OCR preset' => [['ocr/text' => 404]],
            'a file Tika cannot read' => [['text/text' => 422]],
        ];
    }

    /** @param array<string, mixed> $probe */
    #[Test]
    #[DataProvider('unsuitableTikas')]
    public function a_tika_that_reads_the_probe_wrongly_gets_no_text_accepted(array $probe): void
    {
        FakeTika::fake(['ocr/text' => 'Schlechter Text'], $probe);

        try {
            $this->client()->extract($this->fileWith('scan'), 'application/pdf');
            $this->fail('The text was accepted.');
        } catch (TextServiceNotReadyException $e) {
            $this->assertStringContainsString('NextSearch needs Tika 4', $e->getMessage());
        }

        $this->assertNotContains('ocr/text', FakeTika::documentRequests());
        $this->assertFalse($this->client()->isReady());
    }

    #[Test]
    public function the_status_follows_the_version_and_the_latest_probe(): void
    {
        FakeTika::fake();
        $this->assertTrue($this->client()->isReady());

        Cache::put('tika.not-ready.text', true);
        $this->assertFalse($this->client()->isReady());

        $this->client()->ensureReady();
        $this->assertTrue($this->client()->isReady());
    }

    #[Test]
    public function tika_3_is_not_ready(): void
    {
        Http::fake(['*/version' => Http::response('Apache Tika 3.4.0')]);

        $this->assertFalse($this->client()->isReady());
    }

    #[Test]
    public function an_unreachable_tika_makes_documents_wait(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $this->expectException(TextServiceNotReadyException::class);

        $this->client()->ensureReady();
    }

    #[Test]
    public function without_german_in_the_configuration_umlauts_are_not_expected(): void
    {
        config(['nextsearch.tika.ocr.languages' => 'eng']);
        FakeTika::fake(['ocr/text' => 'Delivery note'], ['ocr/text' => 'NextSearch *probe* Grin & S6hne']);

        $this->assertTrue($this->client()->extract($this->fileWith('scan'), 'application/pdf')->ocrUsed);
    }

    #[Test]
    public function the_queue_waits_longer_than_a_document_may_take(): void
    {
        $job = new ProcessDocumentJob(new Document, new IndexRun);

        $this->assertGreaterThan($job->timeout, config('queue.connections.redis.retry_after'));
        $this->assertLessThan($job->timeout, config('nextsearch.tika.timeout'));
    }

    private function client(): TikaClient
    {
        return $this->app->make(TikaClient::class);
    }

    private function fileWith(string $contents): string
    {
        $file = tempnam(sys_get_temp_dir(), 'nextsearch-test-');
        file_put_contents($file, $contents);

        return $file;
    }
}
