<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * A spot to measure from: its route as straight pieces, or its point as one piece without a length. Two ways are
 * compared piece by piece, so the lines are made simpler first, and what is nearer than that is said to meet. The
 * pieces are kept in stretches with the area around each, so that those far from each other are passed over.
 */
final readonly class Way
{
    private const float METERS_PER_DEGREE = 111_195.0;
    private const float TOLERANCE_METERS = 50.0;
    private const int PIECES_IN_A_STRETCH = 32;

    /** @var list<array{Area, non-empty-list<array{float, float, float, float, float, float}>}> */
    private array $stretches;

    /**
     * @param list<array{float, float, float, float, float, float}> $pieces the latitude and longitude it starts at,
     *     those it ends at, how far along the route it starts, and its length, in meters
     */
    private function __construct(array $pieces, private bool $isRoute)
    {
        $this->stretches = array_map(static fn (array $stretch): array => [Area::around([
            ...array_map(static fn (array $piece): array => [$piece[0], $piece[1]], $stretch),
            ...array_map(static fn (array $piece): array => [$piece[2], $piece[3]], $stretch),
        ]), $stretch], array_chunk($pieces, self::PIECES_IN_A_STRETCH));
    }

    public static function of(Spot $spot): self
    {
        $route = $spot->route;
        if ($route === null) {
            $place = [$spot->position->latitude, $spot->position->longitude];

            return new self([[...$place, ...$place, 0.0, 0.0]], false);
        }
        $pieces = [];
        $length = 0.0;
        foreach ($route->points() as $line) {
            $before = null;
            foreach (SimplerLine::of($line, self::TOLERANCE_METERS) as $point) {
                if ($before !== null) {
                    $meters = Position::fromTrusted(...$before)->metersTo(Position::fromTrusted(...$point));
                    $pieces[] = [...$before, ...$point, $length, $meters];
                    $length += $meters;
                }
                $before = $point;
            }
        }
        // the simpler line is a little shorter than the route
        $share = $length > 0.0 ? $route->meters / $length : 1.0;

        return new self(array_map(
            static fn (array $p): array => [$p[0], $p[1], $p[2], $p[3], $p[4] * $share, $p[5] * $share],
            $pieces,
        ), true);
    }

    /** Where the two are nearest, the first such place along this one; null when that is farther than `$most`. */
    public function nearest(self $other, float $most): ?Near
    {
        // what is within the tolerance meets
        $most = max($most, self::TOLERANCE_METERS);
        $near = null;
        foreach ($this->stretches as [$area, $pieces]) {
            $wide = $area->widenedBy($near->meters ?? $most);
            $others = [];
            foreach ($other->stretches as [$otherArea, $otherPieces]) {
                if ($wide->overlaps($otherArea)) {
                    $others[] = $otherPieces;
                }
            }
            foreach ($others === [] ? [] : $pieces as $piece) {
                foreach ($others as $otherPieces) {
                    $near = $this->nearer($piece, $otherPieces, $other->isRoute, $near, $most);
                    if ($near?->meters === 0.0) {
                        return $near;
                    }
                }
            }
        }

        return $near;
    }

    /**
     * The nearest of some pieces to one of this way, when it is nearer than what was found before.
     *
     * @param array{float, float, float, float, float, float} $piece
     * @param non-empty-list<array{float, float, float, float, float, float}> $others
     */
    private function nearer(array $piece, array $others, bool $isOtherRoute, ?Near $near, float $most): ?Near
    {
        [$south, $west, $north, $east, $start, $length] = $piece;
        $limit = $near->meters ?? $most;
        // on a flat map in meters around the start of the piece, exact enough for places near each other
        $eastward = self::METERS_PER_DEGREE * cos(deg2rad(($south + $north) / 2));
        $dx = ($east - $west) * $eastward;
        $dy = ($north - $south) * self::METERS_PER_DEGREE;
        [$left, $right] = [min(0.0, $dx), max(0.0, $dx)];
        [$bottom, $top] = [min(0.0, $dy), max(0.0, $dy)];
        foreach ($others as $other) {
            $ax = ($other[1] - $west) * $eastward;
            $bx = ($other[3] - $west) * $eastward;
            if (($ax < $left - $limit && $bx < $left - $limit) || ($ax > $right + $limit && $bx > $right + $limit)) {
                continue;
            }
            $ay = ($other[0] - $south) * self::METERS_PER_DEGREE;
            $by = ($other[2] - $south) * self::METERS_PER_DEGREE;
            if (($ay < $bottom - $limit && $by < $bottom - $limit) || ($ay > $top + $limit && $by > $top + $limit)) {
                continue;
            }
            [$meters, $share, $shareOther] = self::between($dx, $dy, $ax, $ay, $bx, $by);
            if ($meters > $limit || ($near !== null && $meters === $limit)) {
                continue;
            }
            $limit = $meters <= self::TOLERANCE_METERS ? 0.0 : $meters;
            $near = new Near(
                $limit,
                $this->isRoute ? $start + $share * $length : null,
                $isOtherRoute ? $other[4] + $shareOther * $other[5] : null,
            );
            if ($limit === 0.0) {
                break;
            }
        }

        return $near;
    }

    /**
     * Two pieces, the first from 0, 0 to dx, dy, the other from a to b.
     *
     * @return array{float, float, float} the meters between them, and which share of each lies before that place
     */
    private static function between(float $dx, float $dy, float $ax, float $ay, float $bx, float $by): array
    {
        $ex = $bx - $ax;
        $ey = $by - $ay;
        $cross = $dx * $ey - $dy * $ex;
        if ($cross !== 0.0) {
            $share = ($ax * $ey - $ay * $ex) / $cross;
            $shareOther = ($ax * $dy - $ay * $dx) / $cross;
            if ($share >= 0.0 && $share <= 1.0 && $shareOther >= 0.0 && $shareOther <= 1.0) {
                return [0.0, $share, $shareOther];
            }
        }
        // not crossing, so an end of one of them is nearest
        $toA = self::share($ax, $ay, $dx, $dy);
        $toB = self::share($bx, $by, $dx, $dy);
        $toStart = self::share(-$ax, -$ay, $ex, $ey);
        $toEnd = self::share($dx - $ax, $dy - $ay, $ex, $ey);
        $ways = [
            [hypot($ax - $toA * $dx, $ay - $toA * $dy), $toA, 0.0],
            [hypot($bx - $toB * $dx, $by - $toB * $dy), $toB, 1.0],
            [hypot($ax + $toStart * $ex, $ay + $toStart * $ey), 0.0, $toStart],
            [hypot($ax + $toEnd * $ex - $dx, $ay + $toEnd * $ey - $dy), 1.0, $toEnd],
        ];

        return min($ways);
    }

    /** Which share of a piece from 0, 0 to dx, dy lies before the place nearest to x, y. */
    private static function share(float $x, float $y, float $dx, float $dy): float
    {
        $squared = $dx * $dx + $dy * $dy;

        return $squared > 0.0 ? max(0.0, min(1.0, ($x * $dx + $y * $dy) / $squared)) : 0.0;
    }
}
