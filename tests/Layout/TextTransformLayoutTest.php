<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Tests\Layout;

use PDF\HtmlToPdf\ConversionOptions;
use PDF\HtmlToPdf\Diagnostics;
use PDF\HtmlToPdf\Drawing\Text;
use PDF\HtmlToPdf\Exception\UnsupportedFeature;
use PDF\HtmlToPdf\Font\FontFace;
use PDF\HtmlToPdf\Font\FontSet;
use PDF\HtmlToPdf\HtmlSource;
use PDF\HtmlToPdf\Layout\InlineFormatter;
use PDF\HtmlToPdf\Layout\InlineBlockSplitter;
use PDF\HtmlToPdf\Layout\InlinePiece;
use PDF\HtmlToPdf\Layout\InlineTransformation;
use PDF\HtmlToPdf\Layout\LayoutEngine;
use PDF\HtmlToPdf\Layout\PagedDocument;
use PDF\HtmlToPdf\Layout\PageSettings;
use PDF\HtmlToPdf\Parsing\HtmlCompiler;
use PDF\HtmlToPdf\Model\Node;
use PDF\HtmlToPdf\Rendering\Renderer;
use PDF\HtmlToPdf\Style\ComputedStyle;
use PDF\HtmlToPdf\Style\Edges;
use PDF\HtmlToPdf\Style\TextTransform;
use PDF\HtmlToPdf\Text\CharacterMapping;
use PDF\Reading\DocumentReader;
use PDF\Reading\EncodedStream;
use PDF\Reading\FileBytes;
use PDF\Reading\PageTreeReader;
use PHPUnit\Framework\TestCase;

final class TextTransformLayoutTest extends TestCase
{
    private static ?FontFace $lato = null;

    public static function setUpBeforeClass(): void
    {
        self::$lato = new FontFace(file_get_contents(__DIR__ . '/../../examples/assets/fonts/Lato-Regular.ttf'));
    }

    public static function tearDownAfterClass(): void
    {
        self::$lato = null;
    }

    public function testCapitalizationCrossesSpansButRestartsAfterAnExplicitBreakOrBlock(): void
    {
        $document = $this->layout('<p>bon<span>jour</span> <span style="text-transform:none">mon</span>de<br>nouveau monde</p><p>autre texte</p>', 'p{text-transform:capitalize}');
        $texts = $this->texts($document);
        self::assertSame('bonjour mondenouveau mondeautre texte', implode('', array_column($texts, 'text')));
        self::assertSame('Bonjour mondeNouveau MondeAutre Texte', implode('', array_map(static fn(Text $text): string => $text->mapping->drawn ?? $text->text, $texts)));
    }

    public function testPreformattedWhitespaceAndExpansionKeepTheCorrectSourceOffsets(): void
    {
        $texts = $this->texts($this->layout('<pre>straße' . "\t" . 'café' . "\n" . 'élan</pre>', 'pre{text-transform:uppercase}'));
        self::assertSame('STRA', substr($texts[0]->mapping->drawn, 0, 4));
        self::assertSame(['straße        café', 'élan'], array_column($texts, 'text'));
        self::assertSame(['STRASSE        CAFÉ', 'ÉLAN'], array_map(static fn(Text $text): string => $text->mapping->drawn, $texts));
    }

    public function testWrappingMeasuresTheDrawnCapitals(): void
    {
        $width = 2 * self::$lato->measure('ABC', 10) + self::$lato->measure(' ', 10) + 0.001;
        $document = $this->layout('<p>abc abc abc</p>', 'p{text-transform:uppercase;width:' . $width . 'pt}');
        $texts = $this->texts($document);
        self::assertSame(['abc abc', 'abc'], array_column($texts, 'text'));
        self::assertSame(['ABC ABC', 'ABC'], array_map(static fn(Text $text): string => $text->mapping->drawn, $texts));
        self::assertNotSame($texts[0]->y, $texts[1]->y);
    }

    public function testMappedAndUnmappedTextCannotAliasInMeasurementCaches(): void
    {
        $formatter = new InlineFormatter(new ConversionOptions(new FontSet(self::$lato)));
        $style = new ComputedStyle(fontSize: 10);
        $mapping = new CharacterMapping('abc', ['A', 'B', 'C']);
        self::assertSame(self::$lato->measure('ABC', 10), $formatter->advance('abc', $style, $mapping));
        self::assertSame(self::$lato->measure('abc', 10), $formatter->advance('abc', $style));
        self::assertSame(self::$lato->measure('ABC', 10), $formatter->advance('abc', $style, $mapping));
    }

    public function testTextTransformPrecedesSmallCapitalsAndKeepsSource(): void
    {
        $texts = $this->texts($this->layout('<p>Abc Straße</p>', 'p{text-transform:uppercase;font-variant:small-caps}'));
        self::assertCount(1, $texts);
        self::assertSame(10.0, $texts[0]->size);
        self::assertFalse($texts[0]->capitals);
        self::assertSame('ABC STRASSE', $texts[0]->mapping->drawn);
        self::assertSame('Abc Straße', $texts[0]->text);
    }

    public function testPdfActualTextKeepsTheOriginalAndDrawsTheExpansion(): void
    {
        $document = $this->layout('<p>aßé</p>', 'p{text-transform:uppercase}');
        $read = (new DocumentReader())->read(new FileBytes((new Renderer())->render($document)));
        $stream = $read->resolve((new PageTreeReader($read))->read()->page(0)->dictionary->get('Contents'));
        self::assertInstanceOf(EncodedStream::class, $stream);
        $operators = $read->streamData($stream);
        self::assertStringContainsString('/ActualText <FEFF006100DF00E9>', $operators);
        self::assertSame(4, preg_match_all('/ Tm/', $operators), 'a sharp s draws two S glyphs');
    }

    public function testUnchangedPiecesStillSupplyCapitalizationContext(): void
    {
        $style = new ComputedStyle(textTransform: TextTransform::Capitalize);
        $pieces = (new InlineTransformation())->apply([new InlinePiece('mon', new ComputedStyle(), 'a'), new InlinePiece('de', $style, 'b'), new InlinePiece('', $style, 'c', lineBreak: true), new InlinePiece('encore', $style, 'd')]);
        self::assertNull($pieces[1]->mapping);
        self::assertSame('Encore', $pieces[3]->mapping->drawn);
    }

    public function testSplittingAnInlineAroundABlockPreservesItsInheritedLanguage(): void
    {
        $inline = new ComputedStyle();
        $block = new ComputedStyle(display: 'block');
        $source = new Node('span', 'span', children: [new Node('first', '#text', text: 'a', language: 'tr'), new Node('block', 'div', style: $block, language: 'tr'), new Node('last', '#text', text: 'b', language: 'tr')], style: $inline, language: 'tr');
        $fragments = (new InlineBlockSplitter())->split([$source]);
        self::assertCount(3, $fragments);
        self::assertSame(['tr', 'tr', 'tr'], array_column($fragments, 'language'));
        self::assertSame($source->children[0], $fragments[0]->children[0]);
        self::assertSame($source->children[2], $fragments[2]->children[0]);
    }

    public function testInheritedLanguageTailoringCannotSilentlyUseGenericCasing(): void
    {
        $this->expectException(UnsupportedFeature::class);
        $this->expectExceptionMessage('Language-specific text-transform for tr');
        $this->layout('<div lang="tr"><p>istanbul</p></div>', 'p{text-transform:uppercase}');
    }

    private function layout(string $html, string $css): PagedDocument
    {
        $options = new ConversionOptions(new FontSet(self::$lato), new PageSettings(300, 400, new Edges(20, 20, 20, 20)));
        $diagnostics = new Diagnostics();
        $document = (new HtmlCompiler())->parse(new HtmlSource($html, '*{margin:0;padding:0}body{font-size:10pt;line-height:12pt}' . $css), $options, $diagnostics);

        return (new LayoutEngine())->layout($document, $options, $diagnostics);
    }

    /** @return list<Text> */
    private function texts(PagedDocument $document): array
    {
        return array_values(array_filter($document->pages[0]->commands, static fn(object $command): bool => $command instanceof Text));
    }
}
