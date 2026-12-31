<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** A named peak or pass of the map (OpenStreetMap). One that somebody reached is a summit. */
final readonly class Peak
{
    private const int LONGEST_NAME = 200;
    /** Two of them this close to each other, with the same name, are one summit. */
    private const float SAME_SUMMIT_METERS = 400.0;

    private function __construct(
        public MapId $id,
        public PeakKind $kind,
        public string $name,
        /** Meters above sea level; null when the map does not say. */
        public ?int $elevation,
        public Position $position,
    ) {
    }

    public static function from(
        MapId $id,
        PeakKind $kind,
        string $name,
        ?int $elevation,
        Position $position,
    ): self|InvalidValue {
        $name = trim($name);

        return match (true) {
            $name === '' => new InvalidValue('name', 'REQUIRED', 'A peak has a name.'),
            mb_strlen($name) > self::LONGEST_NAME => new InvalidValue('name', 'TOO_LONG', 'The name is too long.'),
            default => new self($id, $kind, $name, $elevation, $position),
        };
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(
        MapId $id,
        PeakKind $kind,
        string $name,
        ?int $elevation,
        Position $position,
    ): self {
        $valid = self::from($id, $kind, $name, $elevation, $position);

        return $valid instanceof self ? $valid : throw new RuntimeException('A stored peak is not one');
    }

    /** This one, or the same summit under another id. A pass beside a peak is often named after it, and is not it. */
    public function isTheSummit(self $other): bool
    {
        return $this->id->equals($other->id) || ($this->kind === $other->kind && $this->isSameSummitAs($other));
    }

    /** Whether the map has one summit twice: two of them close together, one's name in the other's. */
    public function isSameSummitAs(self $other): bool
    {
        return $this->position->metersTo($other->position) <= self::SAME_SUMMIT_METERS
            && $this->sharesNameWith($other);
    }

    /** Whether the words of one name are all in the other: "Kettle Hill" and "Kettle Hill / Teakogel". */
    private function sharesNameWith(self $other): bool
    {
        $mine = self::words($this->name);
        $theirs = self::words($other->name);

        return array_diff($mine, $theirs) === [] || array_diff($theirs, $mine) === [];
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        $words = explode(' ', strtr(mb_strtolower($name), ['-' => ' ', '/' => ' ', ',' => ' ']));

        return array_values(array_filter($words, static fn (string $word): bool => $word !== ''));
    }
}
