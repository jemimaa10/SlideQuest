<?php

namespace App\Pipeline;

use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

/**
 * Reads the text of a .pptx file: per slide, its title, its text lines
 * (paragraphs and table rows) and its speaker notes.
 *
 * A .pptx is a zip of XML files; this reads them directly, so no Office
 * library is needed. Pictures are ignored, so slides that are only images
 * come out empty.
 */
class PptxParser
{
    private const NS = [
        'p' => 'http://schemas.openxmlformats.org/presentationml/2006/main',
        'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main',
        'r' => 'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
        'rel' => 'http://schemas.openxmlformats.org/package/2006/relationships',
    ];

    /** Placeholders that hold slide furniture, not content. */
    private const SKIPPED_PLACEHOLDERS = ['sldNum', 'dt', 'ftr', 'hdr', 'sldImg'];

    /**
     * @return array<int, array{number: int, title: string, lines: string[], notes: string}>
     */
    public function parse(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new PipelineException('This file is not a readable .pptx. Old .ppt files need to be saved as .pptx first.');
        }

        try {
            $order = $this->slideOrder($zip);
            if ($order === []) {
                throw new PipelineException('No slides were found in this file.');
            }

            $slides = [];
            foreach ($order as $index => $slidePath) {
                $xml = $zip->getFromName($slidePath);
                if ($xml === false) {
                    continue;
                }
                [$title, $lines] = $this->readSlide($xml);
                $slides[] = [
                    'number' => $index + 1,
                    'title' => $title,
                    'lines' => $lines,
                    'notes' => $this->readNotes($zip, $slidePath),
                ];
            }

            return $slides;
        } finally {
            $zip->close();
        }
    }

    /**
     * Slide file paths in presentation order (from ppt/presentation.xml),
     * falling back to the slideN.xml numbering.
     *
     * @return string[]
     */
    private function slideOrder(ZipArchive $zip): array
    {
        $presentation = $zip->getFromName('ppt/presentation.xml');
        $rels = $this->relationships($zip, 'ppt/_rels/presentation.xml.rels', 'ppt/');
        if ($presentation !== false && $rels !== []) {
            $xpath = $this->xpath($presentation);
            $paths = [];
            foreach ($xpath->query('//p:sldIdLst/p:sldId') as $sldId) {
                $id = $sldId->getAttributeNS(self::NS['r'], 'id');
                if (isset($rels[$id]['target']) && $zip->locateName($rels[$id]['target']) !== false) {
                    $paths[] = $rels[$id]['target'];
                }
            }
            if ($paths !== []) {
                return $paths;
            }
        }

        $numbered = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $m)) {
                $numbered[(int) $m[1]] = $name;
            }
        }
        ksort($numbered);

        return array_values($numbered);
    }

    /**
     * @return array{0: string, 1: string[]}
     */
    private function readSlide(string $xml): array
    {
        $xpath = $this->xpath($xml);
        $title = '';
        $lines = [];

        foreach ($xpath->query('//p:sp') as $shape) {
            $type = $this->placeholderType($xpath, $shape);
            if (in_array($type, self::SKIPPED_PLACEHOLDERS, true)) {
                continue;
            }
            $isTitle = in_array($type, ['title', 'ctrTitle'], true);
            foreach ($xpath->query('.//a:p', $shape) as $paragraph) {
                $text = $this->paragraphText($xpath, $paragraph);
                if ($text === '') {
                    continue;
                }
                if ($isTitle) {
                    $title = trim($title.' '.$text);
                } else {
                    $lines[] = $text;
                }
            }
        }

        // tables live in graphic frames, not in shapes
        foreach ($xpath->query('//a:tbl/a:tr') as $row) {
            $cells = [];
            foreach ($xpath->query('./a:tc', $row) as $cell) {
                $parts = [];
                foreach ($xpath->query('.//a:p', $cell) as $paragraph) {
                    $text = $this->paragraphText($xpath, $paragraph);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
                $cells[] = implode(' ', $parts);
            }
            if (array_filter($cells, fn ($c) => $c !== '') !== []) {
                $lines[] = implode(' | ', $cells);
            }
        }

        return [$title, $lines];
    }

    private function readNotes(ZipArchive $zip, string $slidePath): string
    {
        $relsPath = dirname($slidePath).'/_rels/'.basename($slidePath).'.rels';
        $rels = $this->relationships($zip, $relsPath, dirname($slidePath).'/');
        foreach ($rels as $rel) {
            if (! str_ends_with($rel['type'], '/notesSlide')) {
                continue;
            }
            $xml = $zip->getFromName($rel['target']);
            if ($xml === false) {
                return '';
            }
            $xpath = $this->xpath($xml);
            $parts = [];
            foreach ($xpath->query('//p:sp') as $shape) {
                $type = $this->placeholderType($xpath, $shape);
                if ($type !== null && $type !== 'body') {
                    continue;
                }
                foreach ($xpath->query('.//a:p', $shape) as $paragraph) {
                    $text = $this->paragraphText($xpath, $paragraph);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
            }

            return implode(' ', $parts);
        }

        return '';
    }

    private function placeholderType(DOMXPath $xpath, DOMElement $shape): ?string
    {
        $ph = $xpath->query('./p:nvSpPr/p:nvPr/p:ph', $shape)->item(0);
        if (! $ph instanceof DOMElement) {
            return null;
        }

        return $ph->getAttribute('type') ?: 'body';
    }

    private function paragraphText(DOMXPath $xpath, DOMElement $paragraph): string
    {
        $text = '';
        foreach ($xpath->query('.//a:t | .//a:br', $paragraph) as $node) {
            $text .= $node->localName === 'br' ? ' ' : $node->textContent;
        }

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /**
     * Relationships of a part: id => [type, target resolved to a zip path].
     *
     * @return array<string, array{type: string, target: string}>
     */
    private function relationships(ZipArchive $zip, string $relsPath, string $baseDir): array
    {
        $xml = $zip->getFromName($relsPath);
        if ($xml === false) {
            return [];
        }
        $xpath = $this->xpath($xml);
        $rels = [];
        foreach ($xpath->query('//rel:Relationship') as $rel) {
            $target = $rel->getAttribute('Target');
            $rels[$rel->getAttribute('Id')] = [
                'type' => $rel->getAttribute('Type'),
                'target' => str_starts_with($target, '/') ? ltrim($target, '/') : $this->resolve($baseDir.$target),
            ];
        }

        return $rels;
    }

    /** Resolve "ppt/slides/../notesSlides/x.xml" to "ppt/notesSlides/x.xml". */
    private function resolve(string $path): string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    private function xpath(string $xml): DOMXPath
    {
        $doc = new DOMDocument();
        if (! @$doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
            throw new PipelineException('The deck contains a slide that could not be read.');
        }
        $xpath = new DOMXPath($doc);
        foreach (self::NS as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }

        return $xpath;
    }
}
