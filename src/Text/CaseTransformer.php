<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Text;

use PDF\HtmlToPdf\Exception\UnsupportedFeature;
use PDF\HtmlToPdf\Style\TextTransform;

/** Unicode case appearance, before font matching, with untouched source provenance. */
final readonly class CaseTransformer
{
    /**
     * Fragments must belong to one inline context. Replaced elements and explicit
     * breaks are represented by a space fragment, so they interrupt a word.
     *
     * @param list<TextFragment> $fragments
     * @return list<CharacterMapping>
     */
    public function transform(array $fragments): array
    {
        $characters = [];
        $lengths = [];
        foreach ($fragments as $fragment) {
            $this->language($fragment);
            if (!mb_check_encoding($fragment->text, 'UTF-8')) {
                throw new \InvalidArgumentException('Case conversion requires valid UTF-8 source.');
            }
            $points = mb_str_split($fragment->text, 1, 'UTF-8');
            $lengths[] = count($points);
            foreach ($points as $point) {
                $characters[] = $point;
            }
        }
        // The Unicode Final_Sigma condition ignores case-ignorable characters.
        // Compute the following cased-character context once, not once per sigma.
        $following = [];
        $cased = false;
        for ($i = count($characters) - 1; $i >= 0; --$i) {
            $following[$i] = $cased;
            if (!$this->ignorable($characters[$i])) {
                $cased = $this->cased($characters[$i]);
            }
        }
        $result = [];
        $index = 0;
        $inWord = false;
        $preceding = false;
        foreach ($fragments as $fragmentIndex => $fragment) {
            $mapped = [];
            for ($local = 0; $local < $lengths[$fragmentIndex]; ++$local, ++$index) {
                $point = $characters[$index];
                $letterOrNumber = preg_match('/[\p{L}\p{N}]/u', $point) === 1;
                $mapped[] = match ($fragment->transform) {
                    TextTransform::None => $point,
                    TextTransform::Uppercase => mb_strtoupper($point, 'UTF-8'),
                    TextTransform::Lowercase => $point === 'Σ' && $preceding && !$following[$index] ? 'ς' : mb_strtolower($point, 'UTF-8'),
                    TextTransform::Capitalize => !$inWord && $letterOrNumber ? mb_convert_case($point, MB_CASE_TITLE, 'UTF-8') : $point,
                };
                if ($letterOrNumber) {
                    $inWord = true;
                } elseif (preg_match('/[\p{M}\p{Pc}]/u', $point) !== 1 && !in_array($point, ["'", '’'], true)) {
                    $inWord = false;
                }
                if (!$this->ignorable($point)) {
                    $preceding = $this->cased($point);
                }
            }
            $result[] = new CharacterMapping($fragment->text, $mapped);
        }

        return $result;
    }

    private function cased(string $character): bool
    {
        return preg_match('/\p{Cased}/u', $character) === 1;
    }

    private function ignorable(string $character): bool
    {
        return preg_match('/\p{Case_Ignorable}/u', $character) === 1;
    }

    private function language(TextFragment $fragment): void
    {
        $language = strtolower(explode('-', $fragment->language)[0]);
        if ($fragment->transform !== TextTransform::None
            && (in_array($language, ['tr', 'az', 'lt'], true)
                || ($language === 'nl' && $fragment->transform === TextTransform::Capitalize)
                || ($language === 'el' && $fragment->transform === TextTransform::Uppercase))) {
            throw new UnsupportedFeature('Language-specific text-transform for ' . $language . ' is outside this Unicode case-mapping profile.');
        }
    }
}
