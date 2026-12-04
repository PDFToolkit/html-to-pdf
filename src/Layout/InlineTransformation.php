<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Layout;

use PDF\HtmlToPdf\Style\TextTransform;
use PDF\HtmlToPdf\Text\CaseTransformer;
use PDF\HtmlToPdf\Text\TextFragment;

/** Preserve word context across inline elements before line breaking divides runs. */
final readonly class InlineTransformation
{
    /** @param list<InlinePiece> $pieces
     * @return list<InlinePiece>
     */
    public function apply(array $pieces): array
    {
        $required = false;
        foreach ($pieces as $piece) {
            $required = $required || $piece->style->textTransform !== TextTransform::None;
        }
        if (!$required) {
            return $pieces;
        }
        $fragments = array_map(static fn(InlinePiece $piece): TextFragment => $piece->text === ''
            ? new TextFragment(' ') : new TextFragment($piece->text, $piece->style->textTransform, $piece->language), $pieces);
        $mappings = (new CaseTransformer())->transform($fragments);
        foreach ($pieces as $index => $piece) {
            if ($piece->text !== '' && $mappings[$index]->drawn !== $piece->text) {
                $pieces[$index] = new InlinePiece(...array_replace(get_object_vars($piece), ['mapping' => $mappings[$index]]));
            }
        }

        return $pieces;
    }
}
