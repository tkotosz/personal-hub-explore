<?php

declare(strict_types=1);

namespace App\Domain;

use Safe\DateTimeImmutable;

/**
 * Says which summits a route or a photo reached: the peaks and passes it came within REACHED_METERS of; or within
 * LEVEL_METERS, when the height recorded there is the summit's. The map's point is often a tower or a stone a few steps
 * from where the way ends, while a road passing below a top is much lower. A pass is wide, and its point is somewhere
 * on it: at its height it was reached from PASS_METERS away.
 *
 * There are too many peaks to hold them all: they are read for one block of the map at a time, and the last blocks
 * stay.
 */
final class SummitFinder
{
    private const float REACHED_METERS = 70.0;
    private const float LEVEL_METERS = 100.0;
    private const float PASS_METERS = 250.0;
    /** Meters up or down: a recorded height is off by a few. */
    private const float SAME_HEIGHT_METERS = 10.0;
    /** Meters in one degree of latitude. */
    private const float METERS_PER_DEGREE = 111_195.0;
    /**
     * The way between two points is compared with the peaks in the squares around its end only. They are wide enough
     * for the longest one of a `Recording`, up to 60 degrees north or south.
     */
    private const float SQUARE_DEGREES = 0.02;
    /** A block is so many squares wide and high. */
    private const int SQUARES_A_SIDE = 10;
    private const int BLOCKS_KEPT = 150;

    private string $version = '';

    /** @var array<string, array<string, list<Peak>>> by block and square */
    private array $blocks = [];

    public function __construct(private readonly Peaks $kept)
    {
    }

    /**
     * @param list<list<array{0: float, 1: float, 2: int, 3?: ?float}>> $lines as in a `Trace`
     * @param list<SummitVisit> $before visits to peaks the map has no more: they stay, unless it has the same summit
     *     as another peak now, which was reached too
     * @return list<SummitVisit> each summit once, when it was closest, in the order they were reached
     */
    public function find(array $lines, array $before = []): array
    {
        $version = $this->kept->version();
        if ($version !== $this->version) {
            $this->version = $version;
            $this->blocks = [];
        }
        /** @var array<string, SummitVisit> $closest */
        $closest = [];
        foreach ($version === '' ? [] : $lines as $line) {
            $from = $square = null;
            $around = [];
            foreach ($line as $to) {
                $from ??= $to;
                $here = self::square($to[0], $to[1]);
                if ($here !== $square) {
                    $square = $here;
                    $around = $this->around(...$here);
                }
                foreach ($around as $peak) {
                    [$meters, $share] = self::closest($peak->position, $from, $to);
                    $id = $peak->id->asString();
                    if (
                        $meters < ($closest[$id]->meters ?? INF)
                        && self::isReached($peak, $meters, self::heightAt($share, $from[3] ?? null, $to[3] ?? null))
                    ) {
                        $time = $from[2] + (int) round(($to[2] - $from[2]) * $share);
                        $closest[$id] = new SummitVisit($peak, new DateTimeImmutable("@$time"), $meters);
                    }
                }
                $from = $to;
            }
        }
        usort($closest, static fn (SummitVisit $a, SummitVisit $b): int => $a->meters <=> $b->meters);
        $visits = self::withoutDoubles([...$closest, ...$before]);
        usort($visits, static fn (SummitVisit $a, SummitVisit $b): int => $a->reachedAt <=> $b->reachedAt);

        return $visits;
    }

    private static function isReached(Peak $peak, float $meters, ?float $height): bool
    {
        return $meters <= self::REACHED_METERS || (
            $meters <= ($peak->kind === PeakKind::Pass ? self::PASS_METERS : self::LEVEL_METERS)
            && $height !== null
            && $peak->elevation !== null
            && abs($height - $peak->elevation) <= self::SAME_HEIGHT_METERS
        );
    }

    /** The height on the way from one point to the next; null when one of them has none. */
    private static function heightAt(float $share, ?float $from, ?float $to): ?float
    {
        return $from === null || $to === null ? null : $from + ($to - $from) * $share;
    }

    /**
     * How close the straight way between two points comes to a place, and where on the way that is (0 at its start,
     * 1 at its end). On a flat map around the place: exact enough for a few hundred meters.
     *
     * @param array{0: float, 1: float, 2: int, 3?: ?float} $from
     * @param array{0: float, 1: float, 2: int, 3?: ?float} $to
     * @return array{float, float} meters, share of the way
     */
    private static function closest(Position $place, array $from, array $to): array
    {
        $eastward = self::METERS_PER_DEGREE * cos(deg2rad($place->latitude));
        $x = ($from[1] - $place->longitude) * $eastward;
        $y = ($from[0] - $place->latitude) * self::METERS_PER_DEGREE;
        $east = ($to[1] - $from[1]) * $eastward;
        $north = ($to[0] - $from[0]) * self::METERS_PER_DEGREE;
        $squared = $east ** 2 + $north ** 2;
        $share = $squared > 0.0 ? max(0.0, min(1.0, -($x * $east + $y * $north) / $squared)) : 0.0;

        return [hypot($x + $share * $east, $y + $share * $north), $share];
    }

    /**
     * @param list<SummitVisit> $visits
     * @return list<SummitVisit> the first of those to the same summit
     */
    private static function withoutDoubles(array $visits): array
    {
        $kept = [];
        foreach ($visits as $visit) {
            if (!array_any($kept, static fn (SummitVisit $other): bool => $visit->peak->isSameSummitAs($other->peak))) {
                $kept[] = $visit;
            }
        }

        return $kept;
    }

    /** @return array{int, int} */
    private static function square(float $latitude, float $longitude): array
    {
        return [(int) floor($latitude / self::SQUARE_DEGREES), (int) floor($longitude / self::SQUARE_DEGREES)];
    }

    /** @return list<Peak> those in the square and in the ones around it */
    private function around(int $row, int $column): array
    {
        $peaks = [];
        for ($r = $row - 1; $r <= $row + 1; ++$r) {
            for ($c = $column - 1; $c <= $column + 1; ++$c) {
                $south = (int) floor($r / self::SQUARES_A_SIDE);
                $west = (int) floor($c / self::SQUARES_A_SIDE);
                $this->blocks["$south $west"] ??= $this->block($south, $west);
                $peaks = [...$peaks, ...$this->blocks["$south $west"]["$r $c"] ?? []];
            }
        }

        return $peaks;
    }

    /** @return array<string, list<Peak>> by square */
    private function block(int $south, int $west): array
    {
        if (count($this->blocks) >= self::BLOCKS_KEPT) {
            array_shift($this->blocks);
        }
        $degrees = self::SQUARES_A_SIDE * self::SQUARE_DEGREES;
        $squares = [];
        $area = new Area($south * $degrees, ($south + 1) * $degrees, $west * $degrees, ($west + 1) * $degrees);
        // a little more: a sum of degrees is not exact
        foreach ($this->kept->near($area->widenedBy(1.0)) as $peak) {
            [$row, $column] = self::square($peak->position->latitude, $peak->position->longitude);
            $squares["$row $column"][] = $peak;
        }

        return $squares;
    }
}
