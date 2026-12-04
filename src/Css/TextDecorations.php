<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Css;

use PDF\HtmlToPdf\Style\TextDecoration;

/** Parse the CSS1 unordered, non-repeating decoration keywords. */
final readonly class TextDecorations
{
    public function parse(string $value): TextDecoration
    {
        $value = strtolower(trim($value, " \t\r\n\f"));
        if ($value === 'none') {
            return new TextDecoration();
        }
        $keywords = preg_split('/[ \t\r\n\f]+/', $value) ?: [];
        $allowed = ['underline', 'overline', 'line-through', 'blink'];
        if ($keywords === [] || count($keywords) !== count(array_unique($keywords)) || array_diff($keywords, $allowed) !== []) {
            throw new \InvalidArgumentException('Expected none or distinct underline, overline, line-through and blink keywords.');
        }

        return new TextDecoration(in_array('underline', $keywords, true), in_array('overline', $keywords, true), in_array('line-through', $keywords, true), in_array('blink', $keywords, true));
    }
}
