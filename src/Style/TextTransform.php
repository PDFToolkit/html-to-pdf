<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Style;

/** CSS1 5.4.5: inherited text appearance, independent of the source characters. */
enum TextTransform: string
{
    case None = 'none';
    case Capitalize = 'capitalize';
    case Uppercase = 'uppercase';
    case Lowercase = 'lowercase';
}
