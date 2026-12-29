<?php

namespace Tests;

/**
 * Looks at what a PDF file really says, instead of at the data that was given to its view.
 */
trait ReadsPdf
{
    /**
     * The words in a PDF file, read from its compressed pages.
     */
    private function textOf(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);
        $text = '';

        foreach ($streams[1] as $stream) {
            preg_match_all('/\(((?:\\\\.|[^\\\\()])*)\)/s', (string) @gzuncompress($stream), $words);
            $text .= implode(' ', array_map(stripslashes(...), $words[1])).' ';
        }

        // The standard fonts of a PDF file write their text in this encoding.
        return mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    /**
     * @param  list<string>  $words
     */
    private function assertLacks(array $words, string $text): void
    {
        foreach ($words as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $text);
        }
    }

    /**
     * Looks at the start of words only, because a made-up name such as "Narpati" contains "rp" too.
     */
    private function assertLacksAmounts(string $text): void
    {
        $this->assertDoesNotMatchRegularExpression('/\bRp/i', $text);
    }
}
