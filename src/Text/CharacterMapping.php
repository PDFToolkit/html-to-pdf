<?php

declare(strict_types=1);

namespace PDF\HtmlToPdf\Text;

/** A visual Unicode mapping with one entry per original Unicode scalar value. */
final readonly class CharacterMapping
{
    /** @var list<string> */
    public array $characters;
    /** @var list<string> */
    private array $sourceCharacters;
    public string $drawn;
    public string $key;

    /** @param array<array-key,string>|null $characters Null keeps the source unchanged; otherwise a list is required. */
    public function __construct(public string $source, ?array $characters = null)
    {
        if (!mb_check_encoding($source, 'UTF-8')) {
            throw new \InvalidArgumentException('Text mapping requires valid UTF-8 source.');
        }
        $points = mb_str_split($source, 1, 'UTF-8');
        $this->sourceCharacters = $points;
        $characters ??= $points;
        if (!array_is_list($characters) || count($characters) !== count($points)) {
            throw new \InvalidArgumentException('A visual mapping must cover every source character exactly once.');
        }
        foreach ($characters as $character) {
            if ($character === '' || !mb_check_encoding($character, 'UTF-8') || mb_strlen($character, 'UTF-8') > 3) {
                throw new \InvalidArgumentException('A case mapping must contain one to three valid Unicode characters.');
            }
        }
        $this->characters = $characters;
        $this->drawn = implode('', $characters);
        // Separators distinguish maps with the same drawn text but different source provenance.
        $this->key = hash('sha256', $source . "\xFF" . implode("\xFF", $characters));
    }

    public function slice(int $offset, int $length): self
    {
        if ($offset < 0 || $length < 0 || $offset + $length > count($this->characters)) {
            throw new \InvalidArgumentException('A mapping slice must stay inside the source.');
        }

        return new self(implode('', array_slice($this->sourceCharacters, $offset, $length)), array_slice($this->characters, $offset, $length));
    }

    public function append(self $next): self
    {
        return new self($this->source . $next->source, [...$this->characters, ...$next->characters]);
    }
}
