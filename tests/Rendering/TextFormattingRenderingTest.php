<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Tests\Rendering;

use PDF\HtmlToPdf\ConversionOptions;
use PDF\HtmlToPdf\Converter;
use PDF\HtmlToPdf\Font\FontCatalog;
use PDF\HtmlToPdf\Font\FontFace;
use PDF\HtmlToPdf\Font\FontSet;
use PDF\HtmlToPdf\HtmlSource;
use PDF\HtmlToPdf\Layout\PageSettings;
use PDF\HtmlToPdf\Style\Edges;
use PDF\Reading\DocumentReader;
use PDF\Reading\EncodedStream;
use PDF\Reading\FileBytes;
use PDF\Reading\PageTreeReader;
use PDF\Syntax\Object\ArrayType;
use PDF\Syntax\Object\DictionaryType;
use PDF\Syntax\Object\NumericType;
use PHPUnit\Framework\TestCase;

/** Serialized links and decorations must span the same expanded PDF text. */
final class TextFormattingRenderingTest extends TestCase
{
    public function testJustifiedFallbackAndSmallCapitalRunsShareOneLinkPerLine(): void
    {
        $noto = new FontFace(file_get_contents(dirname(__DIR__) . '/Fixtures/fonts/NotoSans-Regular.ttf'));
        $lato = new FontFace(file_get_contents(dirname(__DIR__, 2) . '/examples/assets/fonts/Lato-Regular.ttf'));
        $fonts = new FontSet($noto, catalog: new FontCatalog(['Lato' => new FontSet($lato)]));
        $html = '<!doctype html><html lang="en"><head><title>Justified links</title><style>*{margin:0;padding:0}body{font:10pt/12pt Lato}p{width:100pt;text-align:justify}a{font-variant:small-caps;text-decoration:underline overline line-through}</style></head><body><p><a href="https://example.test/">' . str_repeat("a\u{211D}b cde ", 6) . 'end</a></p></body></html>';
        $result = (new Converter())->convert(new HtmlSource($html), new ConversionOptions($fonts, new PageSettings(300, 400, new Edges(20, 20, 20, 20))));
        self::assertSame([], $result->diagnostics);
        $read = (new DocumentReader())->read(new FileBytes($result->pdf));
        $page = (new PageTreeReader($read))->read()->page(0);
        $annotations = $read->resolve($page->dictionary->get('Annots'));
        self::assertInstanceOf(ArrayType::class, $annotations);
        self::assertGreaterThan(2, count($annotations));
        foreach ($annotations->items as $index => $reference) {
            $link = $read->resolve($reference);
            self::assertInstanceOf(DictionaryType::class, $link);
            $rectangle = $read->resolve($link->get('Rect'));
            self::assertInstanceOf(ArrayType::class, $rectangle);
            self::assertInstanceOf(NumericType::class, $rectangle->items[0]);
            self::assertInstanceOf(NumericType::class, $rectangle->items[2]);
            self::assertLessThanOrEqual(20, $rectangle->items[0]->value);
            self::assertGreaterThan(18, $rectangle->items[0]->value);
            if ($index < count($annotations) - 1) {
                self::assertEqualsWithDelta(120, $rectangle->items[2]->value, 1e-4, 'one link covers the exact expanded advance across face and size changes');
            } else {
                self::assertLessThan(120, $rectangle->items[2]->value, 'the final line has no justification expansion');
            }
        }
        $contents = $read->resolve($page->dictionary->get('Contents'));
        self::assertInstanceOf(EncodedStream::class, $contents);
        $operators = $read->streamData($contents);
        self::assertGreaterThan(0, preg_match_all('/ActualText <FEFF0020>.*?1 0 0 1 ([0-9.]+) [0-9.]+ Tm.*?ActualText <FEFF[0-9A-F]+>.*?1 0 0 1 ([0-9.]+) [0-9.]+ Tm/s', $operators, $spaces));
        self::assertGreaterThan($lato->measure(' ', 10), (float) $spaces[2][0] - (float) $spaces[1][0], 'the PDF positions after a soft-line space include expansion');
        $lastSpace = array_key_last($spaces[1]);
        self::assertEqualsWithDelta($lato->measure(' ', 10), (float) $spaces[2][$lastSpace] - (float) $spaces[1][$lastSpace], 1e-8, 'the final-line space retains its natural advance');
        self::assertSame(3 * count($annotations), preg_match_all('/[0-9.]+ [0-9.]+ ([0-9.]+) ([0-9.]+) re/', $operators, $rectangles));
        foreach (array_slice($rectangles[1], 0, -3) as $width) {
            self::assertEqualsWithDelta(100, (float) $width, 1e-4, 'each expanded line has three full-width decoration strokes');
        }
        self::assertGreaterThan(0, preg_match_all('/ActualText <FEFF([0-9A-F]+)>/', $operators, $actual));
        $source = implode('', array_map(static fn(string $hex): string => mb_convert_encoding(hex2bin($hex), 'UTF-8', 'UTF-16BE'), $actual[1]));
        self::assertSame(str_repeat("a\u{211D}bcde", 6) . 'end', str_replace(' ', '', $source), 'visual small capitals and fallback retain the original reading text');
    }
}
