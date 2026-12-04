<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Style;

/** The element's own computed decoration; propagation is represented separately. */
final readonly class TextDecoration
{
    public function __construct(public bool $underline = false, public bool $overline = false, public bool $lineThrough = false, public bool $blink = false) {}

    public function visible(): bool
    {
        return $this->underline || $this->overline || $this->lineThrough;
    }

    public function css(): string
    {
        $lines = [];
        if ($this->underline) {
            $lines[] = 'underline';
        }
        if ($this->overline) {
            $lines[] = 'overline';
        }
        if ($this->lineThrough) {
            $lines[] = 'line-through';
        }
        if ($this->blink) {
            $lines[] = 'blink';
        }

        return $lines === [] ? 'none' : implode(' ', $lines);
    }
}
