<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Tests\Css;

use PDF\HtmlToPdf\Diagnostics;
use PDF\HtmlToPdf\Exception\UnsupportedFeature;
use PDF\HtmlToPdf\Style\TextTransform;
use PDF\HtmlToPdf\Tests\Parsing\CompilerTestCase;
use PDF\HtmlToPdf\UnsupportedPolicy;
use PHPUnit\Framework\Attributes\DataProvider;

final class TextTransformTest extends CompilerTestCase
{
    public function testInheritanceAndCssWideKeywordsPreserveComputedEnum(): void
    {
        $document = $this->compile('<div id="parent"><p id="p">hello <span id="reset">world</span></p><p id="unset">x</p><p id="initial">x</p><p id="explicit">x</p></div>', '#parent{text-transform:Uppercase}#reset{text-transform:none}#unset{text-transform:unset}#initial{text-transform:initial}#explicit{text-transform:inherit}');
        foreach (['parent', 'p', 'unset', 'explicit'] as $id) {
            self::assertSame(TextTransform::Uppercase, $this->find($document->root, $id)->style->textTransform);
        }
        foreach (['reset', 'initial'] as $id) {
            self::assertSame(TextTransform::None, $this->find($document->root, $id)->style->textTransform);
        }
        self::assertSame('hello ', $this->find($document->root, 'p')->children[0]->text, 'the compiled document keeps its original source');
    }

    /** @return iterable<string,array{string}> */
    public static function invalidValues(): iterable
    {
        foreach (['full-width', 'small-caps', 'uppercase lowercase', 'revert', 'capitalize uppercase'] as $value) {
            yield $value => [$value];
        }
    }

    #[DataProvider('invalidValues')]
    public function testValuesOutsideCss1AreRejected(string $value): void
    {
        $this->expectException(UnsupportedFeature::class);
        $this->compile('<p>x</p>', 'p{text-transform:' . $value . '}');
    }

    public function testAnInvalidDeclarationDoesNotEraseAnEarlierValidValue(): void
    {
        $diagnostics = new Diagnostics(UnsupportedPolicy::Report);
        $document = $this->compile('<p id="p">x</p>', 'p{text-transform:capitalize;text-transform:full-width}', $this->options(policy: UnsupportedPolicy::Report), $diagnostics);
        self::assertSame(TextTransform::Capitalize, $this->find($document->root, 'p')->style->textTransform);
        self::assertCount(1, $diagnostics->all());
    }

    public function testLanguageIsInheritedForTextWithoutRewritingOriginalAttributes(): void
    {
        $document = $this->compile('<html lang="fr"><body><div id="parent" lang="tr"><p id="p">i<span id="child" lang="en">i</span></p></div></body></html>');
        $p = $this->find($document->root, 'p');
        self::assertSame('fr', $document->root->language);
        self::assertSame('tr', $p->language);
        self::assertSame('tr', $p->children[0]->language);
        self::assertSame('en', $this->find($document->root, 'child')->children[0]->language);
        self::assertNull($p->attribute('lang'));
    }
}
