<?php

namespace App\Pipeline;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Container\Container;
use ZipArchive;

/**
 * Reads the text of a .pptx file: per slide, its title, its text lines
 * (paragraphs and table rows) and its speaker notes.
 *
 * A .pptx is a zip of XML files; this reads them directly, so no Office
 * library is needed. Pictures are ignored, so slides that are only images
 * come out empty. SmartArt text is read from its diagram part. Hidden
 * slides are kept as empty entries, so the numbers of the other slides
 * still match what students see in PowerPoint.
 *
 * A small upload can unzip to gigabytes, so every part is size-checked
 * before it is read (limits in config/slidequest.php, "pptx").
 */
class PptxParser
{
    private const NS = [
        'p' => 'http://schemas.openxmlformats.org/presentationml/2006/main',
        'a' => 'http://schemas.openxmlformats.org/drawingml/2006/main',
        'r' => 'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
        'rel' => 'http://schemas.openxmlformats.org/package/2006/relationships',
        'dgm' => 'http://schemas.openxmlformats.org/drawingml/2006/diagram',
    ];

    private const TOO_LARGE = 'This deck is too large to read.';

    private int $maxPartBytes;

    private int $maxTotalBytes;

    private int $maxSlides;

    /** Unzipped bytes read so far from the current file. */
    private int $bytesRead = 0;

    /** Leave a limit null to use the config value (or its default outside Laravel). */
    public function __construct(?int $maxPartBytes = null, ?int $maxTotalBytes = null, ?int $maxSlides = null)
    {
        $this->maxPartBytes = $maxPartBytes ?? self::setting('max_part_bytes', 5 * 1024 * 1024);
        $this->maxTotalBytes = $maxTotalBytes ?? self::setting('max_total_bytes', 50 * 1024 * 1024);
        $this->maxSlides = $maxSlides ?? self::setting('max_slides', 300);
    }

    /** Placeholders that hold slide furniture, not content. */
    private const SKIPPED_PLACEHOLDERS = ['sldNum', 'dt', 'ftr', 'hdr', 'sldImg'];

    /**
     * @return array<int, array{number: int, title: string, lines: string[], notes: string, hidden?: bool}>
     */
    public function parse(string $path): array
    {
        $this->bytesRead = 0;
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new PipelineException('This file is not a readable .pptx. Old .ppt files need to be saved as .pptx first.');
        }

        try {
            $order = $this->slideOrder($zip);
            if ($order === []) {
                throw new PipelineException('No slides were found in this file.');
            }
            if (count($order) > $this->maxSlides) {
                throw new PipelineException("This deck has more than {$this->maxSlides} slides. Split it into smaller decks.");
            }

            $slides = [];
            foreach ($order as $index => $slidePath) {
                $xml = $this->read($zip, $slidePath);
                if ($xml === false) {
                    continue;
                }
                $xpath = $this->xpath($xml);
                if ($this->isHidden($xpath)) {
                    // keep the slot empty: PowerPoint still counts hidden slides, and
                    // items are checked against the slide count (PackValidator)
                    $slides[] = ['number' => $index + 1, 'title' => '', 'lines' => [], 'notes' => '', 'hidden' => true];
                    continue;
                }
                $rels = $this->relationships($zip, dirname($slidePath).'/_rels/'.basename($slidePath).'.rels', dirname($slidePath).'/');
                [$title, $lines] = $this->readSlide($xpath);
                $slides[] = [
                    'number' => $index + 1,
                    'title' => $title,
                    'lines' => array_merge($lines, $this->readDiagrams($zip, $xpath, $rels)),
                    'notes' => $this->readNotes($zip, $rels),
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
        $presentation = $this->read($zip, 'ppt/presentation.xml');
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

    /** A slide hidden in PowerPoint has show="0" on its root element. */
    private function isHidden(DOMXPath $xpath): bool
    {
        return in_array($xpath->document->documentElement->getAttribute('show'), ['0', 'false'], true);
    }

    /**
     * @return array{0: string, 1: string[]}
     */
    private function readSlide(DOMXPath $xpath): array
    {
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

    /**
     * SmartArt text, one line per point, in the order the diagrams appear on
     * the slide. The text is not in the slide itself but in a diagram data
     * part the slide links to (graphicFrame > dgm:relIds r:dm="rIdN").
     *
     * @param  array<string, array{type: string, target: string}>  $rels
     * @return string[]
     */
    private function readDiagrams(ZipArchive $zip, DOMXPath $slide, array $rels): array
    {
        $lines = [];
        foreach ($slide->query('//dgm:relIds') as $relIds) {
            $rel = $rels[$relIds->getAttributeNS(self::NS['r'], 'dm')] ?? null;
            if ($rel === null || ! str_ends_with($rel['type'], '/diagramData')) {
                continue;
            }
            $xml = $this->read($zip, $rel['target']);
            if ($xml === false) {
                continue;
            }
            $xpath = $this->xpath($xml);
            // connector points (parTrans, sibTrans) and the root (doc) normally
            // have no text, so skipping empty points drops them
            foreach ($xpath->query('//dgm:ptLst/dgm:pt') as $point) {
                $parts = [];
                foreach ($xpath->query('./dgm:t/a:p', $point) as $paragraph) {
                    $text = $this->paragraphText($xpath, $paragraph);
                    if ($text !== '') {
                        $parts[] = $text;
                    }
                }
                if ($parts !== []) {
                    $lines[] = implode(' ', $parts);
                }
            }
        }

        return $lines;
    }

    /** @param  array<string, array{type: string, target: string}>  $rels */
    private function readNotes(ZipArchive $zip, array $rels): string
    {
        foreach ($rels as $rel) {
            if (! str_ends_with($rel['type'], '/notesSlide')) {
                continue;
            }
            $xml = $this->read($zip, $rel['target']);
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
        $xml = $this->read($zip, $relsPath);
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

    /**
     * A part's unzipped content, or false when the zip has no such part.
     * The size from the zip directory is checked first, so a part that
     * would unzip to gigabytes is refused before it is loaded.
     */
    private function read(ZipArchive $zip, string $name): string|false
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return false;
        }
        $size = (int) $stat['size'];
        $this->bytesRead += $size;
        if ($size > $this->maxPartBytes || $this->bytesRead > $this->maxTotalBytes) {
            throw new PipelineException(self::TOO_LARGE);
        }
        if ($size === 0) {
            return '';
        }

        // read at most the checked size, in case the zip lies about it
        return $zip->getFromName($name, $size);
    }

    /**
     * A limit from config/slidequest.php ("pptx"). Plain unit tests run
     * without Laravel, so fall back to the default when there is no config.
     */
    private static function setting(string $key, int $default): int
    {
        $app = Container::getInstance();

        return $app->bound('config') ? (int) $app->make('config')->get("slidequest.pptx.{$key}", $default) : $default;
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
