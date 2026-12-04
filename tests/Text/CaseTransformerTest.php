<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Tests\Text;

use PDF\HtmlToPdf\Exception\UnsupportedFeature;
use PDF\HtmlToPdf\Style\TextTransform;
use PDF\HtmlToPdf\Text\CaseTransformer;
use PDF\HtmlToPdf\Text\CharacterMapping;
use PDF\HtmlToPdf\Text\TextFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CaseTransformerTest extends TestCase
{
    /** @return iterable<string,array{string,TextTransform,string}> */
    public static function examples(): iterable
    {
        yield 'unchanged' => ['aB éß', TextTransform::None, 'aB éß'];
        yield 'full uppercase' => ['café Straße λя 123', TextTransform::Uppercase, 'CAFÉ STRASSE ΛЯ 123'];
        yield 'lowercase' => ['CAFÉ STRASSE ΛЯ 123', TextTransform::Lowercase, 'café strasse λя 123'];
        yield 'capitalize leaves remaining letters alone' => ['éCOLE bonjour-monde', TextTransform::Capitalize, 'ÉCOLE Bonjour-Monde'];
        yield 'titlecase distinct from uppercase' => ['ǳuro ßeta', TextTransform::Capitalize, 'ǲuro Sseta'];
        yield 'apostrophe inside word' => ["l'été 'bonjour' rock’n’roll", TextTransform::Capitalize, "L'été 'Bonjour' Rock’n’roll"];
        yield 'decomposed accented letter' => ["e\u{0301}COLE", TextTransform::Capitalize, "E\u{0301}COLE"];
        yield 'Greek final sigma' => ['ΟΣ ΟΣΑ Σ ΣΟ ΟΣ́', TextTransform::Lowercase, 'ος οσα σ σο ος́'];
        yield 'connector punctuation is not a letter' => ['_hello foo_bar', TextTransform::Capitalize, '_Hello Foo_bar'];
        yield 'no-break space boundary' => ["one\u{A0}two", TextTransform::Capitalize, "One\u{A0}Two"];
    }

    #[DataProvider('examples')]
    public function testTheVisualMappingDoesNotRewriteItsSource(string $source, TextTransform $transform, string $visual): void
    {
        $mapping = (new CaseTransformer())->transform([new TextFragment($source, $transform)])[0];
        self::assertSame($source, $mapping->source);
        self::assertSame($visual, $mapping->drawn);
        self::assertCount(mb_strlen($source, 'UTF-8'), $mapping->characters);
    }

    public function testWordAndSigmaContextCrossInlineBoundariesAndUntransformedFragments(): void
    {
        $mappings = (new CaseTransformer())->transform([
            new TextFragment('bon', TextTransform::Capitalize),
            new TextFragment('jour', TextTransform::Capitalize),
            new TextFragment(' mon', TextTransform::None),
            new TextFragment('de', TextTransform::Capitalize),
            new TextFragment(' Ο', TextTransform::Lowercase),
            new TextFragment('Σ', TextTransform::Lowercase),
            new TextFragment('Α Ο', TextTransform::None),
            new TextFragment('Σ', TextTransform::Lowercase),
        ]);
        self::assertSame(['Bon', 'jour', ' mon', 'de', ' ο', 'σ', 'Α Ο', 'ς'], array_column($mappings, 'drawn'));
    }

    public function testMappingSlicingAndConcatenationKeepExpansionProvenance(): void
    {
        $mapping = (new CaseTransformer())->transform([new TextFragment('aßé', TextTransform::Uppercase)])[0];
        $first = $mapping->slice(0, 2);
        self::assertSame('aß', $first->source);
        self::assertSame(['A', 'SS'], $first->characters);
        self::assertSame('ASS', $first->drawn);
        self::assertEquals($mapping, $first->append($mapping->slice(2, 1)));
        self::assertNotSame((new CharacterMapping('ab', ['A', 'BC']))->key, (new CharacterMapping('ab', ['AB', 'C']))->key);
    }

    /** @return iterable<string,array{string,TextTransform}> */
    public static function languageTailoring(): iterable
    {
        yield 'Turkish' => ['tr-TR', TextTransform::Uppercase];
        yield 'Azeri' => ['az', TextTransform::Lowercase];
        yield 'Lithuanian' => ['lt', TextTransform::Lowercase];
        yield 'Dutch titlecase' => ['nl-NL', TextTransform::Capitalize];
        yield 'Greek uppercase' => ['el', TextTransform::Uppercase];
    }

    #[DataProvider('languageTailoring')]
    public function testUnsupportedLanguageTailoringIsExplicit(string $language, TextTransform $transform): void
    {
        $this->expectException(UnsupportedFeature::class);
        $this->expectExceptionMessage('Language-specific text-transform');
        (new CaseTransformer())->transform([new TextFragment('i', $transform, $language)]);
    }

    public function testNoneDoesNotRequestLanguageSpecificCasing(): void
    {
        self::assertSame('i', (new CaseTransformer())->transform([new TextFragment('i', TextTransform::None, 'tr')])[0]->drawn);
    }

    public function testMappingsCannotDropSourceCharacters(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CharacterMapping('aß', ['A']);
    }

    public function testMappingsHaveABoundedExpansion(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CharacterMapping('a', ['ABCDE']);
    }
}
