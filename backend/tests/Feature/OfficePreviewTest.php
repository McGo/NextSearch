<?php

namespace Tests\Feature;

use App\Services\Preview\PreviewRenderer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class OfficePreviewTest extends TestCase
{
    /**
     * Gotenberg 9 answers 400 to any form field it does not know, and the
     * Gotenberg 8 names are among them. Only fields both versions take may go out.
     */
    public function test_the_conversion_sends_only_fields_gotenberg_knows(): void
    {
        config([
            'nextsearch.preview.enabled' => true,
            'nextsearch.preview.office.enabled' => true,
        ]);

        // The error ends the run right after the request, so no pdftoppm is needed.
        Http::fake(['*/forms/libreoffice/convert' => Http::response('', 503)]);

        $file = tempnam(sys_get_temp_dir(), 'office');
        file_put_contents($file, 'content');

        try {
            app(PreviewRenderer::class)->render($file, 'docx', 'test-uuid');
            $this->fail('A failed conversion has to throw.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('503', $e->getMessage());
        } finally {
            unlink($file);
        }

        Http::assertSent(function (Request $request): bool {
            $fields = array_column($request->data(), 'name');
            sort($fields);

            return $fields === ['files', 'landscape'];
        });
    }
}
