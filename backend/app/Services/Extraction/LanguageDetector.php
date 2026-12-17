<?php

namespace App\Services\Extraction;

use Nitotm\Eld\EldDataFile;
use Nitotm\Eld\EldMode;
use Nitotm\Eld\LanguageDetector as Eld;

/**
 * Tells the language a text is written in, as an ISO 639-1 code. Runs offline
 * on the n-gram tables that ship with the library.
 */
class LanguageDetector
{
    /** Letters in different words. Below that a guess is worth nothing. */
    private const MIN_LETTERS = 20;

    /** The library looks at the first 1000 bytes of what it is given. */
    private const SAMPLE_CHARACTERS = 500;

    /** Spread over the text, so a foreign cover page does not decide alone. */
    private const MAX_SAMPLES = 9;

    private ?Eld $eld = null;

    /**
     * Null when there is too little text or no language stands out: tables of
     * numbers, part lists, garbage from a bad scan.
     */
    public function detect(string $text): ?string
    {
        $votes = [];

        foreach ($this->samples($text) as $sample) {
            if ($this->lettersInWords($sample) < self::MIN_LETTERS) {
                continue;
            }

            $result = $this->eld()->detect($sample);

            if ($result->isReliable()) {
                $votes[$result->language] = ($votes[$result->language] ?? 0) + 1;
            }
        }

        // On a tie the language that comes first in the text wins.
        arsort($votes);
        $language = array_key_first($votes);

        // The index tells zh-CN from zh-TW, the library does not.
        return $language === 'zh' ? null : $language;
    }

    /**
     * @return list<string>
     */
    private function samples(string $text): array
    {
        $length = mb_strlen($text);
        $count = min(self::MAX_SAMPLES, max(1, intdiv($length, self::SAMPLE_CHARACTERS)));
        $distance = intdiv($length, $count);

        return array_map(
            fn (int $i) => mb_substr($text, $i * $distance, self::SAMPLE_CHARACTERS),
            range(0, $count - 1),
        );
    }

    /**
     * Counts only words of four letters and more, each once. Part numbers,
     * units and the same line repeated over and over say nothing.
     */
    private function lettersInWords(string $text): int
    {
        preg_match_all('/(?<![\pL\pN])\pL{4,}(?![\pL\pN])/u', $text, $matches);

        return mb_strlen(implode('', array_unique($matches[0])));
    }

    /** Takes about 8 MB, so it is only loaded once there is a text. */
    private function eld(): Eld
    {
        return $this->eld ??= new Eld(EldDataFile::MEDIUM, null, EldMode::MODE_BYTES);
    }
}
