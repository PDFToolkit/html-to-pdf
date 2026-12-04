<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Tests\Layout;

use PDF\HtmlToPdf\ConversionOptions;
use PDF\HtmlToPdf\Diagnostics;
use PDF\HtmlToPdf\Drawing\Image;
use PDF\HtmlToPdf\Drawing\RadioButton;
use PDF\HtmlToPdf\Drawing\Rectangle;
use PDF\HtmlToPdf\Drawing\Text;
use PDF\HtmlToPdf\Font\FontCatalog;
use PDF\HtmlToPdf\Font\FontFace;
use PDF\HtmlToPdf\Font\FontSet;
use PDF\HtmlToPdf\FormControls;
use PDF\HtmlToPdf\HtmlSource;
use PDF\HtmlToPdf\Layout\InlineFormatter;
use PDF\HtmlToPdf\Layout\InlinePiece;
use PDF\HtmlToPdf\Layout\LayoutEngine;
use PDF\HtmlToPdf\Layout\PagedDocument;
use PDF\HtmlToPdf\Layout\PageSettings;
use PDF\HtmlToPdf\Parsing\HtmlCompiler;
use PDF\HtmlToPdf\Resource\ImageAsset;
use PDF\HtmlToPdf\Resource\ResourceCatalog;
use PDF\HtmlToPdf\Style\Color;
use PDF\HtmlToPdf\Style\ComputedStyle;
use PDF\HtmlToPdf\Style\Edges;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Text formatting uses the same advances for pagination, paint, backgrounds and links. */
final class TextFormattingLayoutTest extends TestCase
{
    private static ?FontFace $noto = null;
    private static ?FontFace $lato = null;

    public static function setUpBeforeClass(): void
    {
        self::$noto = new FontFace(file_get_contents(__DIR__ . '/../Fixtures/fonts/NotoSans-Regular.ttf'));
        self::$lato = new FontFace(file_get_contents(__DIR__ . '/../../examples/assets/fonts/Lato-Regular.ttf'));
    }

    public static function tearDownAfterClass(): void
    {
        self::$noto = self::$lato = null;
    }

    public function testSoftWrappedLinesReachTheRightEdgeButTheLastLineKeepsItsNaturalSpaces(): void
    {
        $lines = $this->lines($this->layout('<p style="width:100pt;text-align:justify">' . str_repeat('alpha beta gamma ', 7) . 'end</p>'));
        self::assertGreaterThan(3, count($lines));
        $last = array_pop($lines);
        foreach ($lines as $line) {
            self::assertEqualsWithDelta(120, $this->end($line), 1e-8);
            self::assertGreaterThan(0, $line[0]->spacing->wordSpacing);
            self::assertNull($line[0]->spacing->letterSpacing);
        }
        self::assertNull($last[0]->spacing->wordSpacing);
        self::assertSame(20.0, $last[0]->x);
        self::assertLessThan(120, $this->end($last));
    }

    public function testForcedBreakAndFollowingFinalLineAreNotJustified(): void
    {
        $lines = $this->lines($this->layout('<p style="width:100pt;text-align:justify">alpha beta<br>' . str_repeat('alpha beta gamma ', 4) . 'end</p>'));
        self::assertSame('alpha beta', $lines[0][0]->text);
        self::assertNull($lines[0][0]->spacing->wordSpacing);
        self::assertLessThan(120, $this->end($lines[0]));
        self::assertEqualsWithDelta(120, $this->end($lines[1]), 1e-8);
        self::assertNull($lines[array_key_last($lines)][0]->spacing->wordSpacing);
    }

    public function testAnAnonymousFragmentBeforeABlockEndsWithoutJustification(): void
    {
        $lines = $this->lines($this->layout('<div style="width:100pt;text-align:justify">alpha beta<div>middle block</div>gamma delta</div>'));
        self::assertCount(3, $lines);
        self::assertSame(['alpha beta', 'middle block', 'gamma delta'], array_map(static fn(array $line): string => $line[0]->text, $lines));
        foreach ($lines as $line) {
            self::assertNull($line[0]->spacing->wordSpacing);
            self::assertSame(20.0, $line[0]->x);
            self::assertLessThan(120, $this->end($line));
        }
    }

    #[DataProvider('preservedSpaces')]
    public function testPreservedWhitespaceIsNotChangedByJustification(string $whiteSpace, string $text): void
    {
        $lines = $this->lines($this->layout('<p style="width:100pt;text-align:justify;white-space:' . $whiteSpace . ';word-spacing:2pt">' . $text . '</p>'));
        self::assertGreaterThan(1, count($lines));
        foreach ($lines as $line) {
            foreach ($line as $run) {
                self::assertSame(2.0, $run->spacing->wordSpacing);
            }
        }
    }

    public static function preservedSpaces(): iterable
    {
        yield ['pre', "alpha beta\ngamma delta"];
        yield ['pre-wrap', 'alpha beta gamma delta epsilon zeta'];
    }

    public function testOnlyEligibleSpacesInMixedWhitespaceRunsExpand(): void
    {
        $lines = $this->lines($this->layout('<p style="width:100pt;text-align:justify">a b <span style="white-space:pre">C D</span> e f g h i j k l m n o p</p>'));
        self::assertGreaterThan(1, count($lines));
        self::assertEqualsWithDelta(120, $this->end($lines[0]), 1e-8);
        $preserved = array_values(array_filter($lines[0], static fn(Text $text): bool => $text->text === 'C D'));
        self::assertCount(1, $preserved);
        self::assertNull($preserved[0]->spacing->wordSpacing);
        self::assertGreaterThan(0, $lines[0][0]->spacing->wordSpacing);
    }

    public function testExplicitLetterAndWordSpacingRemainAdditive(): void
    {
        $lines = $this->lines($this->layout('<p style="width:130pt;text-align:justify;letter-spacing:1pt;word-spacing:2pt">' . str_repeat('alpha beta gamma ', 4) . 'end</p>'));
        self::assertGreaterThan(2, count($lines));
        self::assertEqualsWithDelta(150, $this->end($lines[0]), 1e-8);
        self::assertGreaterThan(2, $lines[0][0]->spacing->wordSpacing);
        foreach ($lines as $line) {
            self::assertSame(1.0, $line[0]->spacing->letterSpacing);
        }
        self::assertSame(2.0, $lines[array_key_last($lines)][0]->spacing->wordSpacing);
    }

    public function testNonBreakingSpacesExpandWithoutBecomingBreakOpportunities(): void
    {
        $width = self::$noto->measure("AA\u{00a0}BB CC", 10) + 1;
        $lines = $this->lines($this->layout('<p style="width:' . $width . 'pt;text-align:justify">AA&nbsp;BB CC DD EE FF GG HH</p>'));
        self::assertStringContainsString("AA\u{00a0}BB", $lines[0][0]->text);
        self::assertSame("AA\u{00a0}BB CC", $lines[0][0]->text);
        self::assertEqualsWithDelta(20 + $width, $this->end($lines[0]), 1e-8);
        $text = $lines[0][0];
        $extra = ($width - self::$noto->measure($text->text, 10)) / 2;
        self::assertEqualsWithDelta($extra, $text->spacing->wordSpacing, 1e-8);
    }

    public function testASoftLineWithoutSpacesKeepsItsNaturalWidth(): void
    {
        $lines = $this->lines($this->layout('<p style="width:45pt;text-align:justify">alpha beta gamma</p>'));
        self::assertCount(3, $lines);
        foreach ($lines as $line) {
            self::assertNull($line[0]->spacing->wordSpacing);
            self::assertLessThan(65, $this->end($line));
        }
    }

    public function testIndentAndFloatExclusionsDefineEachJustifiedLineWidth(): void
    {
        $lines = $this->lines($this->layout('<div style="float:left;width:40pt;height:24pt"></div><p style="width:180pt;text-indent:10pt;text-align:justify">' . str_repeat('alpha beta gamma ', 10) . 'end</p>'));
        self::assertSame(70.0, $lines[0][0]->x);
        self::assertSame(60.0, $lines[1][0]->x);
        self::assertSame(20.0, $lines[2][0]->x);
        array_pop($lines);
        foreach ($lines as $line) {
            self::assertEqualsWithDelta(200, $this->end($line), 1e-8);
        }
    }

    public function testPaginationDoesNotTreatTheBottomOfAPageAsTheLastParagraphLine(): void
    {
        $document = $this->layout('<p style="width:90pt;line-height:18pt;orphans:1;widows:1;text-align:justify;text-decoration:underline">' . str_repeat('alpha beta gamma ', 12) . 'end</p>', new PageSettings(200, 80, new Edges(10, 10, 10, 10)));
        self::assertGreaterThan(2, count($document->pages));
        $lines = $this->lines($document);
        $last = array_pop($lines);
        foreach ($lines as $line) {
            self::assertEqualsWithDelta(100, $this->end($line), 1e-8);
        }
        self::assertNull($last[0]->spacing->wordSpacing);
        foreach ($document->pages as $page) {
            $texts = array_values(array_filter($page->commands, static fn($command): bool => $command instanceof Text));
            $rectangles = array_values(array_filter($page->commands, static fn($command): bool => $command instanceof Rectangle));
            self::assertCount(count($texts), $rectangles);
            foreach ($texts as $index => $text) {
                self::assertEqualsWithDelta($text->y + 1, $rectangles[$index]->y, 1e-8);
            }
        }
    }

    public function testFallbackSmallCapitalsAndTransformedExpansionsShareTheJustifiedAdvance(): void
    {
        $document = $this->layout('<p style="width:120pt;text-align:justify;font-family:Lato,Noto;font-variant:small-caps;text-transform:uppercase"><a href="https://example.test/" style="background:yellow;text-decoration:underline">' . str_repeat("a\u{211D}ß bcd ", 6) . 'end</a></p>');
        $lines = $this->lines($document);
        self::assertGreaterThan(2, count($lines));
        self::assertContains(self::$noto, array_column($lines[0], 'font'));
        self::assertContains(self::$lato, array_column($lines[0], 'font'));
        self::assertStringContainsString('ß', implode('', array_column($lines[0], 'text')));
        self::assertStringContainsString('SS', implode('', array_map(static fn(Text $text): string => $text->mapping?->drawn ?? $text->text, $lines[0])));
        array_pop($lines);
        foreach ($lines as $line) {
            self::assertEqualsWithDelta(140, $this->end($line), 1e-8);
            foreach ($line as $text) {
                self::assertSame('https://example.test/', $text->uri);
            }
        }
        $rectangles = $this->rectangles($document);
        foreach (array_slice($rectangles, 0, -2) as $rectangle) {
            self::assertEqualsWithDelta(120, $rectangle->width, 1e-8, 'backgrounds and underlines follow the expanded line');
        }
    }

    public function testSmallCapitalRunsUseTheSameWordExpansionAsFullSizeRuns(): void
    {
        $lines = $this->lines($this->layout('<p style="width:120pt;text-align:justify;font-variant:small-caps">' . str_repeat('Alpha Beta Gamma ', 5) . 'end</p>'));
        self::assertContains(true, array_column($lines[0], 'capitals'));
        self::assertContains(false, array_column($lines[0], 'capitals'));
        array_pop($lines);
        foreach ($lines as $line) {
            self::assertEqualsWithDelta(140, $this->end($line), 1e-8);
        }
    }

    public function testAncestorDecorationKeepsItsColorPositionAndThicknessAcrossDescendantStyles(): void
    {
        $document = $this->layout('<p style="color:red;text-decoration:underline overline line-through">before<span style="color:blue;font-size:20pt;line-height:24pt;text-decoration:none">child</span>after</p>');
        $texts = $this->lines($document)[0];
        $rectangles = $this->rectangles($document);
        self::assertCount(3, $texts);
        self::assertCount(9, $rectangles);
        self::assertEquals(new Color(0, 0, 1), $texts[1]->color);
        foreach ($rectangles as $index => $rectangle) {
            self::assertEquals(new Color(1, 0, 0), $rectangle->color);
            self::assertSame(0.625, $rectangle->height);
            self::assertEqualsWithDelta($texts[0]->y + [1, -8, -3][$index % 3], $rectangle->y, 1e-8);
            $text = $texts[intdiv($index, 3)];
            self::assertEqualsWithDelta($text->x, $rectangle->x, 1e-8);
            self::assertEqualsWithDelta($this->end([$text]) - $text->x, $rectangle->width, 1e-8);
        }
    }

    public function testDescendantAddsItsOwnLayerWithoutReplacingTheAncestor(): void
    {
        $document = $this->layout('<p style="color:red;text-decoration:underline">A<span style="color:blue;text-decoration:line-through">B</span>C</p>');
        $texts = $this->lines($document)[0];
        $rectangles = $this->rectangles($document);
        self::assertCount(4, $rectangles);
        self::assertEquals(new Color(1, 0, 0), $rectangles[1]->color);
        self::assertEquals(new Color(0, 0, 1), $rectangles[2]->color);
        self::assertSame($texts[1]->x, $rectangles[1]->x);
        self::assertSame($texts[1]->x, $rectangles[2]->x);
        self::assertEqualsWithDelta($texts[1]->y - 3, $rectangles[2]->y, 1e-8);
    }

    public function testDecorationsCrossInFlowBlocksButDoNotEnterFloats(): void
    {
        $document = $this->layout('<div style="color:red;text-decoration:underline"><div style="float:left;width:30pt">float</div><div style="color:blue">flow</div></div>');
        $texts = array_merge(...$this->lines($document));
        $rectangles = $this->rectangles($document);
        self::assertCount(1, $rectangles);
        $flow = array_values(array_filter($texts, static fn(Text $text): bool => $text->text === 'flow'))[0];
        self::assertSame($flow->x, $rectangles[0]->x);
        self::assertEquals(new Color(1, 0, 0), $rectangles[0]->color);
    }

    public function testImagesAndStaticRadiosCreateGapsInDecoration(): void
    {
        $document = $this->layout('<p style="text-decoration:underline">A<img src="asset:logo" alt="logo" style="width:10pt;height:10pt">B<input type="radio" checked>C</p>', controls: FormControls::StaticSnapshot);
        $texts = array_merge(...$this->lines($document));
        $rectangles = $this->rectangles($document);
        self::assertCount(3, $rectangles);
        self::assertCount(3, $texts);
        self::assertCount(1, array_filter($document->pages[0]->commands, static fn($command): bool => $command instanceof Image));
        self::assertCount(1, array_filter($document->pages[0]->commands, static fn($command): bool => $command instanceof RadioButton));
        foreach ($texts as $index => $text) {
            self::assertSame($text->x, $rectangles[$index]->x);
            self::assertEqualsWithDelta($this->end([$text]) - $text->x, $rectangles[$index]->width, 1e-8);
        }
        self::assertGreaterThan($rectangles[0]->x + $rectangles[0]->width, $rectangles[1]->x);
        self::assertGreaterThan($rectangles[1]->x + $rectangles[1]->width, $rectangles[2]->x);
    }

    public function testBlinkIsAcceptedAsStaticTextWithoutADecorationStroke(): void
    {
        $document = $this->layout('<p style="text-decoration:blink">static text</p>');
        self::assertSame('static text', $this->lines($document)[0][0]->text);
        self::assertSame([], $this->rectangles($document));
    }

    public function testLegacyUnderlineConstructorStillProducesAStroke(): void
    {
        $style = new ComputedStyle(underline: true);
        $formatter = new InlineFormatter(new ConversionOptions(new FontSet(self::$noto)));
        $lines = $formatter->format([new InlinePiece('legacy', $style, 'p')], 0, 100, $style, 'p');
        self::assertCount(1, array_filter($lines[0]->commands, static fn($command): bool => $command instanceof Rectangle));
    }

    private function layout(string $html, ?PageSettings $page = null, FormControls $controls = FormControls::Reject): PagedDocument
    {
        $image = new ImageAsset(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zl1sAAAAASUVORK5CYII='));
        $fonts = new FontSet(self::$noto, catalog: new FontCatalog(['Lato' => new FontSet(self::$lato), 'Noto' => new FontSet(self::$noto)]));
        $options = new ConversionOptions($fonts, $page ?? new PageSettings(240, 400, new Edges(20, 20, 20, 20)), resources: new ResourceCatalog(['asset:logo' => $image]), formControls: $controls);
        $diagnostics = new Diagnostics();
        $document = (new HtmlCompiler())->parse(new HtmlSource('<style>*{margin:0;padding:0}body{font-size:10pt;line-height:12pt}</style>' . $html), $options, $diagnostics);
        $result = (new LayoutEngine())->layout($document, $options, $diagnostics);
        self::assertSame([], array_filter($diagnostics->all(), static fn($diagnostic): bool => !in_array($diagnostic->code, ['font.small-caps-synthesis', 'form.static-radio'], true)));

        return $result;
    }

    /** @return list<list<Text>> */
    private function lines(PagedDocument $document): array
    {
        $lines = [];
        foreach ($document->pages as $index => $page) {
            foreach ($page->commands as $command) {
                if ($command instanceof Text) {
                    $lines[$index . ':' . $command->y][] = $command;
                }
            }
        }

        return array_values($lines);
    }

    /** @param list<Text> $line */
    private function end(array $line): float
    {
        $last = $line[array_key_last($line)];

        return $last->x + $last->font->measure($last->text, $last->size, $last->spacing, $last->capitals, $last->mapping);
    }

    /** @return list<Rectangle> */
    private function rectangles(PagedDocument $document): array
    {
        return array_values(array_filter(array_merge(...array_column($document->pages, 'commands')), static fn($command): bool => $command instanceof Rectangle));
    }
}
