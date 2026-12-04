<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Style;

/** Decoration keeps the color and font size of the element that introduced it. */
final readonly class TextDecorationLayer
{
    public function __construct(public TextDecoration $decoration, public Color $color, public float $fontSize)
    {
        if (!is_finite($fontSize) || $fontSize <= 0) {
            throw new \InvalidArgumentException('Text decoration requires a positive finite font size.');
        }
    }
}
