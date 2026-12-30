<?php

declare(strict_types=1);

namespace App\Application\ShowNear\Component;

use App\Application\NameCountry;
use App\Application\ShowNear\Data\NearQuery;
use App\Application\ShowNear\Data\NearSpot;
use App\Application\ShowNear\Data\NearSpots;
use App\Domain\InvalidValue;
use App\Domain\Spot;
use App\Domain\Spots;
use App\Domain\Way;

/** Measured from line to line, or to the point of a spot that has none. */
final readonly class FindNear
{
    private const float MOST_METERS = 500_000.0;

    public function __construct(private Spots $spots, private NameCountry $show)
    {
    }

    public function __invoke(NearQuery $query): NearSpots|InvalidValue
    {
        $most = $query->withinMeters;
        if (!is_finite($most) || $most < 0.0 || $most > self::MOST_METERS) {
            $message = sprintf('Ask for 0 to %d meters.', self::MOST_METERS);

            return new InvalidValue('withinMeters', 'INVALID', $message);
        }
        $spots = $this->spots->all();
        $one = array_find($spots, static fn (Spot $spot): bool => $spot->id->asString() === strtolower($query->id));
        if ($one === null) {
            return new NearSpots([]);
        }
        $way = Way::of($one);
        $found = [];
        foreach ($spots as $spot) {
            $near = $spot === $one ? null : $way->nearest(Way::of($spot), $most);
            if ($near !== null) {
                $found[] = new NearSpot($this->show->of($spot), $near);
            }
        }
        usort($found, static fn (NearSpot $a, NearSpot $b): int => $a->near->meters <=> $b->near->meters);

        return new NearSpots($found);
    }
}
