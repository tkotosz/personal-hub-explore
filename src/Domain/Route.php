<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The line of a spot that is a way to go, such as a bike ride. More than one line where it has gaps. When nothing
 * better is known it is not exact: straight from one place it goes through to the next.
 */
final readonly class Route
{
    /** No corner that was left out is farther from the line than this. */
    private const float TOLERANCE_METERS = 10.0;
    /** Some 2,000 kilometers recorded every ten meters. Beyond it the memory does not hold them. */
    private const int MOST_POINTS = 200_000;

    /** @param non-empty-list<string> $lines as `EncodedLine` writes them */
    private function __construct(
        public bool $isExact,
        /** Measured before the line was made simpler, without the gaps. */
        public float $meters,
        public array $lines,
    ) {
    }

    /**
     * @param list<list<array{float, float}>> $lines latitudes and longitudes, in degrees
     * @param string $field where they stand in what was asked
     */
    public static function along(array $lines, string $field): self|InvalidValue
    {
        return self::of(true, $lines, $field);
    }

    /** @param list<array{float, float}> $stops places it goes through, in order */
    public static function through(array $stops, string $field): self|InvalidValue
    {
        return self::of(false, [$stops], $field);
    }

    /**
     * For values from a trusted store.
     *
     * @param non-empty-list<string> $lines
     */
    public static function fromTrusted(bool $isExact, float $meters, array $lines): self
    {
        return new self($isExact, $meters, $lines);
    }

    public function start(): Position
    {
        return Position::fromTrusted(...$this->points()[0][0]);
    }

    /** @return non-empty-list<non-empty-list<array{float, float}>> latitudes and longitudes, in degrees */
    public function points(): array
    {
        $lines = array_values(array_filter(
            array_map(EncodedLine::read(...), $this->lines),
            static fn (array $line): bool => $line !== [],
        ));

        return $lines === [] ? throw new RuntimeException('A stored route has no line') : $lines;
    }

    /** @param list<list<array{float, float}>> $lines */
    private static function of(bool $isExact, array $lines, string $field): self|InvalidValue
    {
        if (array_sum(array_map(count(...), $lines)) > self::MOST_POINTS) {
            return new InvalidValue($field, 'TOO_LONG', 'This is too long for one route.');
        }
        $meters = 0.0;
        $kept = [];
        foreach ($lines as $line) {
            $length = 0.0;
            $before = null;
            foreach ($line as [$latitude, $longitude]) {
                $here = Position::from($latitude, $longitude);
                if ($here instanceof InvalidValue) {
                    return new InvalidValue($field, $here->code, $here->message);
                }
                $length += $before?->metersTo($here) ?? 0.0;
                $before = $here;
            }
            if ($length > 0.0) {
                $meters += $length;
                $kept[] = EncodedLine::of($isExact ? SimplerLine::of($line, self::TOLERANCE_METERS) : $line);
            }
        }

        return $kept === []
            ? new InvalidValue($field, 'NO_LINE', 'There is no line in this: a route has two points at least.')
            : new self($isExact, $meters, $kept);
    }
}
