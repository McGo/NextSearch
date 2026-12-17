<?php

namespace Tests\Feature;

use App\Services\Extraction\ExtractionResult;
use App\Services\Extraction\TikaClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Runs against a real Tika with the configuration from docker-compose.yml and
 * is skipped without one: `make check-tika`. The CI does the same.
 */
class TikaContractTest extends TestCase
{
    private const OFFICE = 'application/vnd.openxmlformats-officedocument.';

    private const LETTER = "Rechnung der Grün & Söhne GmbH, Straße 5, Köln\n\nRechnungsnummer: RE-2026-99\n\n"
        ."*Sternchen* und # Raute, Preis_netto 100,00 €\n\nÜberweisung größerer Beträge bitte bis 31.12.2026";

    protected function setUp(): void
    {
        if (! getenv('TIKA_CONTRACT_URL')) {
            $this->markTestSkipped('TIKA_CONTRACT_URL is not set.');
        }

        parent::setUp();
        config(['nextsearch.tika.url' => getenv('TIKA_CONTRACT_URL')]);
    }

    /** @return array<string, array{string, string, string}> */
    public static function plainTexts(): array
    {
        return [
            'PDF' => ['text.pdf', 'application/pdf', self::LETTER],
            'Word' => ['offer.docx', self::OFFICE.'wordprocessingml.document', "Angebot für Grün & Söhne\nStraße, Größe, Übergröße *kein Markdown*\n Menge Preis_netto\n 3 Fünf\n\n1. Erstens"],
            'Excel' => ['table.xlsx', self::OFFICE.'spreadsheetml.sheet', "Umsätze\n Größe Straße\n 12.5 Grün & Söhne"],
            'email with an attachment' => ['mail.eml', 'message/rfc822', "Schöne Grüße aus Düsseldorf, anbei das Angebot über die Dachziegel.\n\n".self::LETTER],
        ];
    }

    #[Test]
    #[DataProvider('plainTexts')]
    public function text_comes_without_markdown_and_with_its_language(string $file, string $mimeType, string $text): void
    {
        $result = $this->extract($file, $mimeType);

        $this->assertSame($text, $result->text);
        $this->assertFalse($result->ocrUsed);
        $this->assertSame('de', $result->metadata['language']);
    }

    #[Test]
    public function a_german_scan_keeps_its_umlauts(): void
    {
        $result = $this->extract('scan.pdf', 'application/pdf');

        $this->assertTrue($result->ocrUsed);
        $this->assertSame('de', $result->metadata['language']);
        $this->assertSame(1, $result->metadata['page_count']);

        foreach (['Grün & Söhne GmbH', 'Müllerstraße 5, 50667 Köln', 'RE-2026-77', 'Überweisung für größere Maßnahmen', 'Schöne Grüße aus Düsseldorf'] as $line) {
            $this->assertStringContainsString($line, $result->text);
        }
    }

    #[Test]
    public function an_email_keeps_sender_recipient_subject_and_date(): void
    {
        $metadata = $this->extract('mail.eml', 'message/rfc822')->metadata;

        $this->assertSame('Jürgen Müller <jm@example.org>', $metadata['mail_from']);
        $this->assertSame('Grün, Anna <anna@example.org>', $metadata['mail_to']);
        $this->assertSame('Dachziegel für Köln', $metadata['mail_subject']);
        $this->assertSame('2026-12-15T09:11:12Z', $metadata['mail_date']);
    }

    #[Test]
    public function the_language_stated_in_a_file_comes_through_unchanged(): void
    {
        // Written in English, declared as de-DE.
        $result = $this->extract('language.docx', self::OFFICE.'wordprocessingml.document');

        $this->assertStringContainsString('Thank you for your order', $result->text);
        $this->assertSame('de-DE', $result->metadata['language']);
    }

    #[Test]
    public function damaged_and_encrypted_files_have_no_text(): void
    {
        $damaged = tempnam(sys_get_temp_dir(), 'nextsearch-test-');
        file_put_contents($damaged, substr(file_get_contents($this->path('text.pdf')), 0, 600));

        foreach ([$this->path('encrypted.pdf'), $damaged] as $file) {
            $this->assertSame('', app(TikaClient::class)->extract($file, 'application/pdf')->text);
        }
    }

    #[Test]
    public function the_status_shows_this_tika_as_ready(): void
    {
        app(TikaClient::class)->ensureReady();

        $this->assertTrue(app(TikaClient::class)->isReady());
    }

    private function extract(string $file, string $mimeType): ExtractionResult
    {
        return app(TikaClient::class)->extract($this->path($file), $mimeType);
    }

    private function path(string $file): string
    {
        return __DIR__.'/../fixtures/tika/'.$file;
    }
}
