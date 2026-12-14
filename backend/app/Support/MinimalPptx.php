<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Writes a bare-bones .pptx (titles, bullet text, tables, speaker notes) for
 * tests and for the sample deck. It has just the parts PptxParser reads;
 * PowerPoint itself may refuse to open it.
 *
 * Each slide: ['title' => string, 'lines' => string[], 'table' => string[][], 'notes' => string]
 */
class MinimalPptx
{
    private const P = 'http://schemas.openxmlformats.org/presentationml/2006/main';
    private const A = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const T_SLIDE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide';
    private const T_NOTES = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/notesSlide';

    /** @param  array<int, array<string, mixed>>  $slides */
    public static function write(string $path, array $slides): void
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write {$path}");
        }

        $ids = '';
        $rels = '';
        foreach (array_values($slides) as $i => $slide) {
            $n = $i + 1;
            $ids .= '<p:sldId id="'.(255 + $n).'" r:id="rId'.$n.'"/>';
            $rels .= '<Relationship Id="rId'.$n.'" Type="'.self::T_SLIDE.'" Target="slides/slide'.$n.'.xml"/>';
            $zip->addFromString("ppt/slides/slide{$n}.xml", self::slideXml($slide));
            if (($slide['notes'] ?? '') !== '') {
                $zip->addFromString("ppt/slides/_rels/slide{$n}.xml.rels", self::xml('<Relationships xmlns="'.self::REL.'">'
                    .'<Relationship Id="rId1" Type="'.self::T_NOTES.'" Target="../notesSlides/notesSlide'.$n.'.xml"/></Relationships>'));
                $zip->addFromString("ppt/notesSlides/notesSlide{$n}.xml", self::notesXml($slide['notes']));
            }
        }

        $zip->addFromString('[Content_Types].xml', self::xml('<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/></Types>'));
        $zip->addFromString('ppt/presentation.xml', self::xml('<p:presentation xmlns:p="'.self::P.'" xmlns:r="'.self::R.'"><p:sldIdLst>'.$ids.'</p:sldIdLst></p:presentation>'));
        $zip->addFromString('ppt/_rels/presentation.xml.rels', self::xml('<Relationships xmlns="'.self::REL.'">'.$rels.'</Relationships>'));
        $zip->close();
    }

    private static function slideXml(array $slide): string
    {
        $shapes = '';
        if (($slide['title'] ?? '') !== '') {
            $shapes .= self::shape('title', [$slide['title']]);
        }
        if (! empty($slide['lines'])) {
            $shapes .= self::shape('body', $slide['lines']);
        }
        $shapes .= self::shape('sldNum', ['7']); // slide number, should be ignored
        if (! empty($slide['table'])) {
            $rows = '';
            foreach ($slide['table'] as $row) {
                $cells = '';
                foreach ($row as $cell) {
                    $cells .= '<a:tc><a:txBody><a:p><a:r><a:t>'.self::esc($cell).'</a:t></a:r></a:p></a:txBody></a:tc>';
                }
                $rows .= '<a:tr>'.$cells.'</a:tr>';
            }
            $shapes .= '<p:graphicFrame><a:graphic><a:graphicData><a:tbl>'.$rows.'</a:tbl></a:graphicData></a:graphic></p:graphicFrame>';
        }

        return self::xml('<p:sld xmlns:p="'.self::P.'" xmlns:a="'.self::A.'" xmlns:r="'.self::R.'"><p:cSld><p:spTree>'.$shapes.'</p:spTree></p:cSld></p:sld>');
    }

    private static function notesXml(string $notes): string
    {
        return self::xml('<p:notes xmlns:p="'.self::P.'" xmlns:a="'.self::A.'"><p:cSld><p:spTree>'
            .self::shape('sldImg', [])
            .self::shape('body', [$notes])
            .'</p:spTree></p:cSld></p:notes>');
    }

    /** @param  string[]  $paragraphs */
    private static function shape(string $placeholder, array $paragraphs): string
    {
        $body = '';
        foreach ($paragraphs as $text) {
            $body .= '<a:p><a:r><a:t>'.self::esc($text).'</a:t></a:r></a:p>';
        }

        return '<p:sp><p:nvSpPr><p:nvPr><p:ph type="'.$placeholder.'"/></p:nvPr></p:nvSpPr><p:txBody>'.$body.'</p:txBody></p:sp>';
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function xml(string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.$body;
    }

    /** A small Stack and Queue lecture, used by the sample command and tests. */
    public static function sampleSlides(): array
    {
        return [
            ['title' => 'Data Structures', 'lines' => []],
            ['title' => 'Agenda', 'lines' => ['Stack', 'Queue', 'Comparison']],
            ['title' => 'Stack', 'lines' => [
                'Stack: a collection where the last item added is the first removed (LIFO)',
                'Push: adds an item to the top of a stack',
                'Pop: removes the item on the top of a stack',
                'Peek: reads the top item without removing it',
            ], 'notes' => 'Think of a pile of plates.'],
            ['title' => 'Queue', 'lines' => [
                'Queue adalah struktur data yang mengikuti prinsip FIFO',
                'Enqueue - adds an item to the rear of a queue',
                'Dequeue - removes the item at the front of a queue',
            ]],
            ['title' => 'Steps to push onto an array stack', 'lines' => [
                '1. Check if the stack is full',
                '2. Increase top by one',
                '3. Store the item at top',
            ]],
            ['title' => 'Stack vs Queue', 'lines' => [], 'table' => [
                ['Stack', 'Queue'],
                ['push', 'enqueue'],
                ['pop', 'dequeue'],
                ['undo history', 'printer jobs'],
            ]],
            ['title' => 'Thank you', 'lines' => ['Any questions?']],
        ];
    }
}
