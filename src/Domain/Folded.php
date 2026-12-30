<?php

declare(strict_types=1);

namespace App\Domain;

/** A text without what people write differently: case, accents, alphabet, spaces and punctuation. */
final readonly class Folded
{
    /** Shorter ones are in many names by chance. */
    private const int LEAST_TO_COMPARE = 4;

    private function __construct(private string $letters)
    {
    }

    public static function of(string $text): self
    {
        $latin = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);
        $letters = '';
        foreach (str_split($latin === false ? strtolower($text) : $latin) as $letter) {
            $letters .= ctype_alnum($letter) ? $letter : '';
        }

        return new self($letters);
    }

    /** A text without any letters is like no other. */
    public function equals(self $other): bool
    {
        return $this->letters !== '' && $this->letters === $other->letters;
    }

    /** How many letters and digits are left. */
    public function length(): int
    {
        return strlen($this->letters);
    }

    public function holds(self $other): bool
    {
        return $other->letters !== '' && str_contains($this->letters, $other->letters);
    }

    /** One of them is a part of the other: Bled and Lake Bled. */
    public function resembles(self $other): bool
    {
        return min(strlen($this->letters), strlen($other->letters)) >= self::LEAST_TO_COMPARE
            && ($this->holds($other) || $other->holds($this));
    }
}
