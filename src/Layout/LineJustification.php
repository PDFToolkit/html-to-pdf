<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Layout;

use PDF\HtmlToPdf\Style\ComputedStyle;
use PDF\HtmlToPdf\Style\TextSpacing;

/** Horizontal inter-word expansion, applied after ordinary line breaking. */
final readonly class LineJustification
{
    /** @param list<InlinePiece> $pieces */
    public function expansion(array $pieces, float $used, float $available, ComputedStyle $style, bool $softWrap): float
    {
        if (!$softWrap || $style->textAlign !== 'justify' || $used >= $available) {
            return 0.0;
        }
        $spaces = 0;
        foreach ($pieces as $piece) {
            if ($piece->image === null && $piece->radio === null && $this->eligible($piece->style)) {
                $spaces += substr_count($piece->text, ' ') + substr_count($piece->text, "\u{00a0}");
            }
        }

        return $spaces === 0 ? 0.0 : ($available - $used) / $spaces;
    }

    public function spacing(ComputedStyle $style, float $expansion): TextSpacing
    {
        return $expansion === 0.0 || !$this->eligible($style)
            ? $style->textSpacing
            : new TextSpacing($style->textSpacing->letterSpacing, ($style->textSpacing->wordSpacing ?? 0.0) + $expansion);
    }

    private function eligible(ComputedStyle $style): bool
    {
        return !in_array($style->whiteSpace, ['pre', 'pre-wrap'], true);
    }
}
