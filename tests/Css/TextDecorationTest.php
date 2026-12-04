<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Tests\Css;

use PDF\HtmlToPdf\Css\Declarations;
use PDF\HtmlToPdf\Diagnostics;
use PDF\HtmlToPdf\Exception\UnsupportedFeature;
use PDF\HtmlToPdf\Style\Color;
use PDF\HtmlToPdf\Tests\Parsing\CompilerTestCase;
use PDF\HtmlToPdf\UnsupportedPolicy;
use PHPUnit\Framework\Attributes\DataProvider;

final class TextDecorationTest extends CompilerTestCase
{
    public function testEveryCombinationIsAcceptedWithoutRepeatingKeywords(): void
    {
        $keywords = ['underline', 'overline', 'line-through', 'blink'];
        for ($mask = 1; $mask < 16; ++$mask) {
            $selected = [];
            foreach ($keywords as $bit => $keyword) {
                if (($mask & (1 << $bit)) !== 0) {
                    $selected[] = $keyword;
                }
            }
            $css = implode(' ', array_reverse($selected));
            $document = $this->compile('<p id="p">Text</p>', '#p{text-decoration:' . strtoupper($css) . '}');
            $style = $this->find($document->root, 'p')->style;
            self::assertSame(implode(' ', $selected), $style->textDecoration->css());
            self::assertCount($mask === 8 ? 0 : 1, $style->decorationLayers());
        }
    }

    public function testPropagationKeepsOriginColorAndSizeDespiteDescendantNone(): void
    {
        $document = $this->compile('<div id="p"><span id="c"><span id="g">Text</span></span></div>', '#p{color:red;font-size:12pt;text-decoration:underline}#c{color:blue;font-size:24pt;text-decoration:none}#g{color:green;text-decoration:overline}');
        $parent = $this->find($document->root, 'p')->style;
        $child = $this->find($document->root, 'c')->style;
        $grandchild = $this->find($document->root, 'g')->style;
        self::assertSame('none', $child->textDecoration->css());
        self::assertSame($parent->decorationLayers()[0], $child->decorationLayers()[0]);
        self::assertEquals(new Color(1, 0, 0), $child->decorationLayers()[0]->color);
        self::assertSame(12.0, $child->decorationLayers()[0]->fontSize);
        self::assertCount(2, $grandchild->decorationLayers());
        self::assertSame($child->decorationLayers()[0], $grandchild->decorationLayers()[0]);
        self::assertEquals(new Color(0, 128 / 255, 0), $grandchild->decorationLayers()[1]->color);
    }

    public function testInheritanceCopiesLocalComputedValueNotPropagatedLines(): void
    {
        $document = $this->compile('<div id="p"><span id="c"><span id="g">Text</span></span><span id="i">Copy</span></div>', '#p{text-decoration:underline}#c{text-decoration:none}#g,#i{text-decoration:inherit}');
        $grandchild = $this->find($document->root, 'g')->style;
        self::assertSame('none', $grandchild->textDecoration->css());
        self::assertCount(1, $grandchild->decorationLayers());
        $inherited = $this->find($document->root, 'i')->style;
        self::assertSame('underline', $inherited->textDecoration->css());
        self::assertCount(2, $inherited->decorationLayers());
    }

    public function testInitialAndUnsetKeepAncestorDecorationWhileFloatStopsIt(): void
    {
        $document = $this->compile('<div><span id="i">A</span><span id="u">B</span><span id="f">C<span id="g">D</span></span></div>', 'div{text-decoration:line-through}#i{text-decoration:initial}#u{text-decoration:unset}#f{float:left;text-decoration:overline}');
        foreach (['i', 'u'] as $id) {
            $style = $this->find($document->root, $id)->style;
            self::assertSame('none', $style->textDecoration->css());
            self::assertSame('line-through', $style->decorationLayers()[0]->decoration->css());
        }
        foreach (['f', 'g'] as $id) {
            $style = $this->find($document->root, $id)->style;
            self::assertCount(1, $style->decorationLayers());
            self::assertSame('overline', $style->decorationLayers()[0]->decoration->css());
        }
    }

    /** @return iterable<string,array{string}> */
    public static function invalidValues(): iterable
    {
        foreach (['', 'none underline', 'underline underline', 'overline none', 'inherit underline', 'under-line', 'wavy', 'red', 'underline,overline'] as $value) {
            yield $value => [$value];
        }
    }

    #[DataProvider('invalidValues')]
    public function testInvalidDecorationsAreRejectedBeforeCascade(string $value): void
    {
        $this->expectException(UnsupportedFeature::class);
        (new Declarations(new Diagnostics()))->expand('text-decoration', $value);
    }

    public function testInvalidImportantValueCannotEraseAValidDeclaration(): void
    {
        $diagnostics = new Diagnostics(UnsupportedPolicy::Report);
        $document = $this->compile('<p id="p">Text</p>', '#p{text-decoration:underline overline;text-decoration:none underline!important}', $this->options(policy: UnsupportedPolicy::Report), $diagnostics);
        self::assertSame('underline overline', $this->find($document->root, 'p')->style->textDecoration->css());
        self::assertCount(1, $diagnostics->all());
    }

    public function testJustifyIsInheritedAndCanBeReset(): void
    {
        $document = $this->compile('<div><p id="a">A</p><p id="b">B</p></div>', 'div{text-align:justify}#b{text-align:initial}');
        self::assertSame('justify', $this->find($document->root, 'a')->style->textAlign);
        self::assertSame('left', $this->find($document->root, 'b')->style->textAlign);
    }
}
