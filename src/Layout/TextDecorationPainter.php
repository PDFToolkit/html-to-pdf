<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Layout;

use PDF\HtmlToPdf\Drawing\Rectangle;
use PDF\HtmlToPdf\Style\TextDecorationLayer;

/** Stable line positions from the originating style, independent of descendant font runs. */
final readonly class TextDecorationPainter
{
    /**
     * @param list<TextDecorationLayer> $layers
     * @return list<Rectangle>
     */
    public function paint(array $layers, float $x, float $baseline, float $width): array
    {
        if ($width <= 0) {
            return [];
        }
        $commands = [];
        foreach ($layers as $layer) {
            $thickness = max(0.5, $layer->fontSize / 16);
            foreach ([[$layer->decoration->underline, 0.1], [$layer->decoration->overline, -0.8], [$layer->decoration->lineThrough, -0.3]] as [$enabled, $offset]) {
                if ($enabled) {
                    $commands[] = new Rectangle($x, $baseline + $layer->fontSize * $offset, $width, $thickness, $layer->color);
                }
            }
        }

        return $commands;
    }
}
