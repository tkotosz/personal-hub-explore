<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The border of a place: one or more closed rings. A point is inside when a line from it to the
 * outside crosses the rings an odd number of times, so a ring within another one is a hole, and a
 * place may have parts that do not touch.
 */
final readonly class Outline
{
    /** Numbers in the shortest ring: three corners. */
    private const int SHORTEST = 6;
    /** Meters in one degree of latitude. */
    private const float METERS_PER_DEGREE = 111_195.0;

    /** @param non-empty-list<list<float>> $rings */
    private function __construct(
        /** Each one latitude, longitude, latitude, … in degrees; its last corner joins the first. */
        public array $rings,
    ) {
    }

    /** @param list<list<float>> $rings */
    public static function from(array $rings): self|InvalidValue
    {
        if ($rings === []) {
            return new InvalidValue('outline', 'REQUIRED', 'The outline has no ring.');
        }
        foreach ($rings as $ring) {
            if (count($ring) < self::SHORTEST || count($ring) % 2 !== 0) {
                return new InvalidValue('outline', 'INVALID_RING', 'A ring has no place within it.');
            }
        }

        return new self($rings);
    }

    /** @param list<string> $lines its rings as `encoded()` gives them, from a trusted store: a mistake there is a bug */
    public static function fromTrusted(array $lines): self
    {
        $outline = self::from(array_map(
            static fn (string $line): array => array_merge(...EncodedLine::read($line)),
            $lines,
        ));

        return $outline instanceof self
            ? $outline
            : throw new RuntimeException('Stored outline is not valid: ' . $outline->message);
    }

    /** @return non-empty-list<string> each ring as an encoded line; its last corner joins the first */
    public function encoded(): array
    {
        return array_map(static function (array $ring): string {
            $corners = [];
            for ($i = 1, $count = count($ring); $i < $count; $i += 2) {
                $corners[] = [$ring[$i - 1], $ring[$i]];
            }

            return EncodedLine::of($corners);
        }, $this->rings);
    }

    public function holds(float $latitude, float $longitude): bool
    {
        $isInside = false;
        foreach ($this->rings as $ring) {
            $count = count($ring);
            $lastLatitude = $ring[$count - 2];
            $lastLongitude = $ring[$count - 1];
            for ($i = 0; $i < $count; $i += 2) {
                $nextLatitude = $ring[$i];
                $nextLongitude = $ring[$i + 1];
                if (
                    ($nextLatitude > $latitude) !== ($lastLatitude > $latitude)
                    && $longitude < ($lastLongitude - $nextLongitude) * ($latitude - $nextLatitude)
                        / ($lastLatitude - $nextLatitude) + $nextLongitude
                ) {
                    $isInside = !$isInside;
                }
                $lastLatitude = $nextLatitude;
                $lastLongitude = $nextLongitude;
            }
        }

        return $isInside;
    }

    /**
     * How far a point is from the border itself, on either side of it. On a flat map around the point: exact
     * enough for some kilometers.
     */
    public function metersFrom(float $latitude, float $longitude): float
    {
        $eastward = self::METERS_PER_DEGREE * cos(deg2rad($latitude));
        $least = INF;
        foreach ($this->rings as $ring) {
            $count = count($ring);
            $ax = ($ring[$count - 1] - $longitude) * $eastward;
            $ay = ($ring[$count - 2] - $latitude) * self::METERS_PER_DEGREE;
            for ($i = 0; $i < $count; $i += 2) {
                $bx = ($ring[$i + 1] - $longitude) * $eastward;
                $by = ($ring[$i] - $latitude) * self::METERS_PER_DEGREE;
                $dx = $bx - $ax;
                $dy = $by - $ay;
                $squared = $dx * $dx + $dy * $dy;
                $share = $squared > 0.0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $squared)) : 0.0;
                $x = $ax + $share * $dx;
                $y = $ay + $share * $dy;
                $least = min($least, $x * $x + $y * $y);
                $ax = $bx;
                $ay = $by;
            }
        }

        return sqrt($least);
    }

    /** The smallest area holding all of it. */
    public function area(): Area
    {
        $south = $west = INF;
        $north = $east = -INF;
        foreach ($this->rings as $ring) {
            foreach ($ring as $i => $degrees) {
                if ($i % 2 === 0) {
                    $south = min($south, $degrees);
                    $north = max($north, $degrees);
                } else {
                    $west = min($west, $degrees);
                    $east = max($east, $degrees);
                }
            }
        }

        return new Area($south, $north, $west, $east);
    }
}
