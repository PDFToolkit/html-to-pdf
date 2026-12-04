<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Text;

use PDF\HtmlToPdf\Style\TextTransform;

/** One source run; adjacent fragments share linguistic word context. */
final readonly class TextFragment
{
    public function __construct(public string $text, public TextTransform $transform = TextTransform::None, public string $language = 'en') {}
}
