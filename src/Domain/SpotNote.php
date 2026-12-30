<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What is worth knowing about a spot, or why it looked good. */
final readonly class SpotNote
{
    private const int LONGEST = 2000;

    private function __construct(private string $text)
    {
    }

    /** Null for an empty text: then there is no note. */
    public static function from(string $text): self|InvalidValue|null
    {
        $text = trim($text);

        return match (true) {
            $text === '' => null,
            mb_strlen($text) <= self::LONGEST => new self($text),
            default => new InvalidValue('note', 'INVALID', sprintf('A note has at most %d characters.', self::LONGEST)),
        };
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $text): self
    {
        $valid = self::from($text);

        return $valid instanceof self ? $valid : throw new RuntimeException('A stored note of a spot is not one');
    }

    public function asString(): string
    {
        return $this->text;
    }

    public function equals(self $other): bool
    {
        return $this->text === $other->text;
    }

    /** Both, each on its own line; this one alone when they say the same or are too long together. */
    public function with(self $other): self
    {
        $both = $this->equals($other) ? null : self::from("$this->text\n$other->text");

        return $both instanceof self ? $both : $this;
    }
}
