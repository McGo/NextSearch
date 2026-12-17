<?php

namespace Tests\Support;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Answers like Tika 4 with the presets from docker-compose.yml. The probe file
 * is read correctly unless a test says otherwise, documents get what the test
 * hands over.
 */
class FakeTika
{
    /**
     * @param  array<string, mixed>  $documents  Body or status by path: text/text, text/json, ocr/text
     * @param  array<string, mixed>  $probe  Replaces the correct answers to the probe, by path
     */
    public static function fake(array $documents = [], array $probe = []): void
    {
        $probeFile = file_get_contents(resource_path('extraction/probe.pdf'));
        $probe += [
            'text/text' => "\nNextSearch *probe*\n\n",
            'text/json' => ['dc:title' => 'NextSearch probe'],
            'ocr/text' => "NextSearch *probe*\n\nGrün & Söhne größer\n",
        ];

        Http::fake([
            '*/version' => Http::response('Apache Tika 4.3.0'),
            '*/tika/preset/*' => function (Request $request) use ($documents, $probe, $probeFile) {
                $path = str($request->url())->after('/preset/')->value();
                $answer = ($request->body() === $probeFile ? $probe : $documents)[$path] ?? '';

                return is_int($answer) ? Http::response('', $answer) : Http::response($answer);
            },
        ]);
    }

    /**
     * The paths the document was sent to, without the probes.
     *
     * @return list<string>
     */
    public static function documentRequests(): array
    {
        $probeFile = file_get_contents(resource_path('extraction/probe.pdf'));

        return Http::recorded(fn (Request $request) => $request->method() === 'PUT' && $request->body() !== $probeFile)
            ->map(fn (array $pair) => str($pair[0]->url())->after('/preset/')->value())
            ->values()
            ->all();
    }
}
