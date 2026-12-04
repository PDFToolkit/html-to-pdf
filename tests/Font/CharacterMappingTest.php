<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Tests\Font;

use PDF\Fonts\OpenType\GlyphText;
use PDF\HtmlToPdf\Exception\UnsupportedFeature;
use PDF\HtmlToPdf\Font\FaceChain;
use PDF\HtmlToPdf\Font\FamilyFace;
use PDF\HtmlToPdf\Font\FontFace;
use PDF\HtmlToPdf\Font\FontLimits;
use PDF\HtmlToPdf\Font\TextItemizer;
use PDF\HtmlToPdf\Font\TextSegment;
use PDF\HtmlToPdf\Style\TextTransform;
use PDF\HtmlToPdf\Text\CaseTransformer;
use PDF\HtmlToPdf\Text\CharacterMapping;
use PDF\HtmlToPdf\Text\TextFragment;
use PHPUnit\Framework\TestCase;

final class CharacterMappingTest extends TestCase
{
    private static ?FontFace $lato = null;
    private static ?FontFace $noto = null;

    public static function setUpBeforeClass(): void
    {
        self::$lato = new FontFace(file_get_contents(__DIR__ . '/../../examples/assets/fonts/Lato-Regular.ttf'));
        self::$noto = new FontFace(file_get_contents(__DIR__ . '/../Fixtures/fonts/NotoSans-Regular.ttf'));
    }

    public static function tearDownAfterClass(): void
    {
        self::$lato = self::$noto = null;
    }

    public function testTransformedGlyphsHaveVisualAdvancesAndOriginalUnicode(): void
    {
        $mapping = (new CaseTransformer())->transform([new TextFragment('aßé', TextTransform::Uppercase)])[0];
        $run = self::$lato->shape('aßé', 10, mapping: $mapping);
        $visual = self::$lato->shape('ASSÉ', 10);
        self::assertEquals($visual->text->layout->sequence->glyphs, $run->text->layout->sequence->glyphs);
        self::assertEquals($visual->text->layout->positions, $run->text->layout->positions);
        self::assertSame($visual->width, $run->width);
        self::assertSame('aßé', $run->text->source->utf8);
        self::assertSame(['0061', '00df', '', '00e9'], array_map(static fn(GlyphText $glyph): string => bin2hex($glyph->unicode->value->value), $run->text->glyphs));
    }

    public function testMatchingUsesTransformedCharactersBeforeSmallCapitals(): void
    {
        $lato = new FamilyFace(self::$lato);
        $noto = new FamilyFace(self::$noto);
        $mapping = (new CaseTransformer())->transform([new TextFragment("a\u{0251}ß", TextTransform::Uppercase)])[0];
        $runs = (new TextItemizer())->itemize($mapping->source, new FaceChain([$lato, $noto], true, false), true, $mapping);
        self::assertSame([[$lato, 'a', 'A', false], [$noto, "\u{0251}", "\u{2C6D}", false], [$lato, 'ß', 'SS', false]], array_map(static fn(TextSegment $run): array => [$run->face, $run->text, $run->mapping->drawn, $run->capitals], $runs));
        $lower = (new CaseTransformer())->transform([new TextFragment('AB', TextTransform::Lowercase)])[0];
        $lowerRuns = (new TextItemizer())->itemize('AB', new FaceChain([$lato], true, false), true, $lower);
        self::assertCount(1, $lowerRuns);
        self::assertTrue($lowerRuns[0]->capitals, 'lowercasing before small capitals changes the synthesized size');
        self::assertEquals(self::$lato->shape('AB', 8)->text->layout->sequence->glyphs, self::$lato->shape('AB', 8, capitals: true, mapping: $lower)->text->layout->sequence->glyphs);
    }

    public function testExpandedVisualGlyphsConsumeTheGlyphBudget(): void
    {
        $face = new FontFace(file_get_contents(__DIR__ . '/../../examples/assets/fonts/Lato-Regular.ttf'), new FontLimits(maxGlyphs: 2));
        $mapping = new CharacterMapping('aß', ['A', 'SS']);
        $this->expectException(UnsupportedFeature::class);
        $this->expectExceptionMessage('glyph budget');
        $face->shape('aß', 10, mapping: $mapping);
    }

    public function testVisualMappingsCannotBypassTheSupportedScriptProfile(): void
    {
        $this->expectException(UnsupportedFeature::class);
        $this->expectExceptionMessage('complex-script shaping');
        self::$lato->shape('a', 10, mapping: new CharacterMapping('a', ['א']));
    }

    public function testAStaleMappingCannotShapeDifferentSourceText(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::$lato->shape('a', 10, mapping: new CharacterMapping('b', ['B']));
    }
}
