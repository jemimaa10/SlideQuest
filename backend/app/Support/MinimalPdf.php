<?php

namespace App\Support;

/**
 * Writes a tiny text-only PDF, one page per slide, for tests and for trying the
 * PDF path without a real deck. Not a general PDF writer.
 */
class MinimalPdf
{
    /** @param  array<int, array{0: string, 1: string[]}>  $pages  [title, lines] per page */
    public static function write(string $path, array $pages): void
    {
        $objects = [];
        $pageIds = [];
        $fontId = 3;
        $next = 4;
        $bodies = [];
        foreach ($pages as [$title, $lines]) {
            $text = "BT /F1 20 Tf 50 740 Td (".self::escape($title).") Tj ET\n";
            $y = 700;
            foreach ($lines as $line) {
                $text .= "BT /F1 14 Tf 50 {$y} Td (".self::escape($line).") Tj ET\n";
                $y -= 24;
            }
            $contentId = $next++;
            $pageId = $next++;
            $bodies[$contentId] = "<< /Length ".strlen($text)." >>\nstream\n{$text}endstream";
            $bodies[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$contentId} 0 R /Resources << /Font << /F1 {$fontId} 0 R >> >> >>";
            $pageIds[] = $pageId;
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageIds)).'] /Count '.count($pageIds).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects += $bodies;
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        file_put_contents($path, $pdf);
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
