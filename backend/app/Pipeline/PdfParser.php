<?php

namespace App\Pipeline;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Reads a PDF (slides exported as PDF, or lecture notes) into the same shape as
 * PptxParser: one "slide" per page, its first line as the title. Pages that are
 * only pictures come out empty and are skipped later, like picture-only slides.
 */
class PdfParser
{
    /** @return array<int, array{number: int, title: string, lines: string[], notes: string}> */
    public function parse(string $path): array
    {
        try {
            $pages = (new Parser)->parseFile($path)->getPages();
        } catch (Throwable) {
            throw new PipelineException('This file is not a readable PDF.');
        }

        $slides = [];
        foreach ($pages as $index => $page) {
            try {
                $text = $page->getText();
            } catch (Throwable) {
                $text = '';
            }
            $lines = array_values(array_filter(array_map(
                fn ($line) => trim(preg_replace('/\s+/u', ' ', $line)),
                preg_split('/\R/u', $text) ?: [],
            ), fn ($line) => $line !== '' && ! preg_match('/^\d{1,3}$/', $line))); // drop bare page numbers
            $slides[] = [
                'number' => $index + 1,
                'title' => $lines[0] ?? '',
                'lines' => array_slice($lines, 1),
                'notes' => '',
            ];
        }

        return $slides;
    }
}
