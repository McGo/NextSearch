<?php

namespace App\Services\Extraction;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/**
 * Talks to the Tika server. The `-full` image ships with Tesseract, so OCR
 * needs no service of its own.
 *
 * How a file is read is set by the presets in Tika's configuration, see
 * docker-compose.yml. With other settings, or another version, Tika still
 * returns a text, just a bad one. So a preset has to read a known file
 * correctly before it gets a document.
 */
class TikaClient
{
    /** Takes the text layer, never runs OCR. */
    private const PRESET_TEXT = 'text';

    /** Renders the pages and recognises the text in them. */
    private const PRESET_OCR = 'ocr';

    /** Seconds. A probe takes less than one, unless Tika is busy. */
    private const PROBE_TIMEOUT = 60;

    /** Seconds the status page remembers a failed probe without a newer one. */
    private const REMEMBER_FAILURE = 1800;

    /** Tika's answers for "unknown format, damaged or encrypted". */
    private const UNREADABLE = [204, 415, 422];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Cache $cache,
        private readonly LanguageDetector $languages,
    ) {}

    /**
     * Pull text and metadata from a local file.
     *
     * PDFs get a first pass without OCR. If that yields hardly any text, the
     * document has no text layer and is processed a second time with OCR.
     *
     * @throws TextServiceNotReadyException
     */
    public function extract(string $file, ?string $mimeType = null): ExtractionResult
    {
        $this->ensureReady();

        $metadata = $this->metadata($file, $mimeType);
        $text = $this->text($file, $mimeType, self::PRESET_TEXT);

        if (! $this->shouldRetryWithOcr($text, $mimeType)) {
            return $this->result($text, $metadata);
        }

        $this->probe(self::PRESET_OCR);
        $ocrText = $this->text($file, $mimeType, self::PRESET_OCR);

        if (mb_strlen(trim($ocrText)) <= mb_strlen(trim($text))) {
            return $this->result($text, $metadata);
        }

        return $this->result($ocrText, $metadata, ocrUsed: true);
    }

    /**
     * Cheap enough to ask before a file is even downloaded.
     *
     * @throws TextServiceNotReadyException
     */
    public function ensureReady(): void
    {
        $this->probe(self::PRESET_TEXT);
    }

    /**
     * For the status display. A probe may have to wait behind a long OCR, so
     * only the outcome of the latest one counts here.
     */
    public function isReady(): bool
    {
        try {
            $version = $this->request(timeout: 5)->get('/version');
        } catch (Throwable) {
            return false;
        }

        return $version->successful()
            && str_starts_with($version->body(), 'Apache Tika 4.')
            && $this->cache->missing($this->failureKey(self::PRESET_TEXT))
            && $this->cache->missing($this->failureKey(self::PRESET_OCR));
    }

    /**
     * What the file says about its language comes first. Tika 4 no longer
     * detects one, so without such a statement the text has to tell.
     *
     * @param  array<string, scalar|null>  $metadata
     */
    private function result(string $text, array $metadata, bool $ocrUsed = false): ExtractionResult
    {
        $language = $metadata['language'] ?? $this->languages->detect($text);

        if ($language !== null) {
            $metadata['language'] = $language;
        }

        return new ExtractionResult($text, $metadata, $ocrUsed);
    }

    /**
     * The probe file has a title, a page with a line of text and a page that is
     * only a picture of text with umlauts. It gives away a missing or different
     * preset, a wrong OCR language, Markdown in the text, OCR where none
     * belongs and a Tika of another major version.
     */
    private function probe(string $preset): void
    {
        $file = resource_path('extraction/probe.pdf');
        $reason = null;

        try {
            $text = $this->text($file, 'application/pdf', $preset, self::PROBE_TIMEOUT);

            $asExpected = $preset === self::PRESET_OCR
                ? str_contains($text, $this->readsGerman() ? 'Grün & Söhne größer' : 'NextSearch')
                : $text === 'NextSearch *probe*'
                    && ($this->metadata($file, 'application/pdf', self::PROBE_TIMEOUT)['title'] ?? null) === 'NextSearch probe';

            if (! $asExpected) {
                $reason = 'it reads the probe file differently than expected';
            }
        } catch (RuntimeException|ConnectionException $e) {
            $reason = $e->getMessage();
        }

        if ($reason === null) {
            $this->cache->forget($this->failureKey($preset));

            return;
        }

        $this->cache->put($this->failureKey($preset), true, self::REMEMBER_FAILURE);

        throw new TextServiceNotReadyException(sprintf(
            'Tika cannot be used. NextSearch needs Tika 4 with the preset "%s" from docker-compose.yml: %s',
            $preset,
            $reason,
        ), previous: $e ?? null);
    }

    private function failureKey(string $preset): string
    {
        return 'tika.not-ready.'.$preset;
    }

    private function readsGerman(): bool
    {
        return in_array('deu', explode('+', (string) config('nextsearch.tika.ocr.languages')), true);
    }

    private function shouldRetryWithOcr(string $text, ?string $mimeType): bool
    {
        if (! config('nextsearch.tika.ocr.enabled')) {
            return false;
        }

        $isScannable = $mimeType === null
            || $mimeType === 'application/pdf'
            || str_starts_with($mimeType, 'image/');

        return $isScannable
            && mb_strlen(trim($text)) < (int) config('nextsearch.tika.ocr.min_characters');
    }

    private function text(string $file, ?string $mimeType, string $preset, ?int $timeout = null): string
    {
        $response = $this->send("/tika/preset/{$preset}/text", $file, $mimeType, $timeout);

        return $response === null ? '' : $this->normalize($response->body());
    }

    /**
     * Goes through the text preset as well: /meta knows no presets and would
     * run OCR over every scan, only to throw the text away.
     *
     * @return array<string, scalar|null>
     */
    private function metadata(string $file, ?string $mimeType, ?int $timeout = null): array
    {
        $response = $this->send('/tika/preset/'.self::PRESET_TEXT.'/json', $file, $mimeType, $timeout);

        return $this->mapMetadata($response?->json() ?? []);
    }

    /**
     * Null means Tika cannot read the file. That is no error, there is just
     * nothing to be had from it.
     */
    private function send(string $path, string $file, ?string $mimeType, ?int $timeout): ?Response
    {
        $response = $this->request($timeout)
            ->withBody($this->body($file), $mimeType ?? 'application/octet-stream')
            ->put($path);

        if (in_array($response->status(), self::UNREADABLE, true)) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Tika responded with %d during text extraction.',
                $response->status(),
            ));
        }

        return $response;
    }

    /**
     * Depending on the format Tika returns dozens of fields in varying spelling.
     * Only what the interface actually shows is kept.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, scalar|null>
     */
    private function mapMetadata(array $raw): array
    {
        $pick = function (array $keys) use ($raw) {
            foreach ($keys as $key) {
                $value = $raw[$key] ?? null;
                $value = is_array($value) ? ($value[0] ?? null) : $value;

                if (is_scalar($value) && trim((string) $value) !== '') {
                    return trim((string) $value);
                }
            }

            return null;
        };

        $pageCount = $pick(['xmpTPg:NPages', 'meta:page-count', 'Page-Count']);

        return array_filter([
            'title' => $pick(['dc:title', 'title']),
            'author' => $pick(['dc:creator', 'meta:author', 'Author']),
            'subject' => $pick(['dc:subject', 'subject']),
            'language' => $pick(['dc:language']),
            'producer' => $pick(['pdf:producer', 'producer']),
            'page_count' => $pageCount !== null ? (int) $pageCount : null,
            // For .eml these are the interesting fields.
            'mail_from' => $pick(['message:from', 'dc:creator']),
            'mail_to' => $pick(['message:to']),
            'mail_subject' => $pick(['dc:title', 'subject']),
            'mail_date' => $pick(['message:raw-header:Date', 'dcterms:created']),
        ], fn ($value) => $value !== null);
    }

    private function body(string $file): mixed
    {
        $handle = fopen($file, 'rb');

        if ($handle === false) {
            throw new RuntimeException(sprintf('File "%s" is not readable.', $file));
        }

        return $handle;
    }

    private function request(?int $timeout = null): PendingRequest
    {
        return $this->http
            ->baseUrl((string) config('nextsearch.tika.url'))
            ->timeout($timeout ?? (int) config('nextsearch.tika.timeout'))
            ->connectTimeout(min(10, $timeout ?? 10));
    }

    /**
     * Tika returns plenty of whitespace from layout information. That bloats the
     * index and disturbs the snippets in the results.
     */
    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
