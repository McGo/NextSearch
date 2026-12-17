<?php

namespace Tests\Unit;

use App\Services\Extraction\LanguageDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class LanguageDetectorTest extends TestCase
{
    private const GERMAN = 'Vielen Dank für Ihre Anfrage vom vergangenen Montag. Wir bieten Ihnen die Eindeckung des Daches mit Tonziegeln an, einschließlich Gerüst und Entsorgung. ';

    private const ENGLISH = 'Thank you for your enquiry of last Monday. We are pleased to offer you the roofing work with clay tiles including scaffolding and disposal. ';

    /** @return array<string, array{string, ?string}> */
    public static function texts(): array
    {
        $rows = '';

        foreach (['Dachziegel rot', 'Firstziegel', 'Unterspannbahn', 'Dachlatte Fichte', 'Regenrinne Zink'] as $i => $article) {
            $rows .= "{$i} {$article} {$i} Stück {$i}4,50 € {$i}13,50 €\n";
        }

        return [
            'German' => [self::GERMAN, 'de'],
            'English' => [self::ENGLISH, 'en'],
            'mostly German' => [str_repeat(self::GERMAN, 20).str_repeat(self::ENGLISH, 5), 'de'],
            'English after a German cover page' => [str_repeat(self::GERMAN, 4).str_repeat(self::ENGLISH, 40), 'en'],
            'a German table' => ["Pos Artikel Menge Einheit Einzelpreis Gesamt\n".str_repeat($rows, 5), 'de'],
            'a short sentence' => ['Der Vertrag endet am 31. Dezember.', 'de'],
            'nothing' => ['', null],
            'one word' => ['Rechnung', null],
            'a name' => ['Max Mustermann', null],
            'only numbers' => [str_repeat("12,50 € 17.12.2026 4711\n", 200), null],
            'part numbers' => [str_repeat("AB-0815;X77Z;QTY;3;EUR\n", 200), null],
            'garbage from a bad scan' => [str_repeat('|l1 ;. ,_ ~ iI!l rn vv ]{ oO0 lI1 ', 40), null],
            'Chinese, where the index tells two scripts apart' => ['尊敬的先生女士，感谢您上周一的询价。我们很高兴为您提供用陶瓦铺设屋顶的工程，包括脚手架和旧瓦片的处理。', null],
        ];
    }

    #[Test]
    #[DataProvider('texts')]
    public function it_names_the_language_or_stays_silent(string $text, ?string $language): void
    {
        $this->assertSame($language, (new LanguageDetector)->detect($text));
    }
}
