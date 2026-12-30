<?php

declare(strict_types=1);

namespace App\Application\SearchRoutes\Component;

use App\Application\SearchRoutes\Data\RouteQuery;
use App\Application\SearchRoutes\Data\RoutesFound;
use App\Domain\Area;
use App\Domain\Folded;
use App\Domain\InvalidValue;
use App\Domain\MapIsSilent;
use App\Domain\MapRoutes;
use App\Domain\Position;
use App\Domain\SourceUnavailable;

final readonly class LookUpRoutes
{
    /** Such as R1. */
    private const int SHORTEST = 2;
    private const int LONGEST = 100;
    private const int MOST_POINTS = 50;
    /** Around the points: a route seldom goes through the middle of a town. */
    private const float AROUND_METERS = 10_000.0;
    /** The map takes too long to look through more than this. */
    private const float WIDEST_METERS = 1_500_000.0;

    public function __construct(private MapRoutes $map)
    {
    }

    public function __invoke(RouteQuery $query): RoutesFound|InvalidValue|MapIsSilent
    {
        $words = trim($query->words);
        if (Folded::of($words)->length() < self::SHORTEST || mb_strlen($words) > self::LONGEST) {
            $message = sprintf('Search for %d to %d letters or digits.', self::SHORTEST, self::LONGEST);

            return new InvalidValue('query', 'INVALID', $message);
        }
        if ($query->near === [] || count($query->near) > self::MOST_POINTS) {
            return new InvalidValue('near', 'INVALID', sprintf('Give 1 to %d points.', self::MOST_POINTS));
        }
        foreach ($query->near as $index => [$latitude, $longitude]) {
            $point = Position::from($latitude, $longitude);
            if ($point instanceof InvalidValue) {
                return new InvalidValue("near.$index.$point->field", $point->code, $point->message);
            }
        }
        $area = Area::around($query->near);
        $corner = Position::fromTrusted($area->south, $area->west);
        if ($corner->metersTo(Position::fromTrusted($area->north, $area->east)) > self::WIDEST_METERS) {
            return new InvalidValue('near', 'TOO_FAR', 'These points are too far from each other.');
        }
        try {
            return new RoutesFound($this->map->find($words, $area->widenedBy(self::AROUND_METERS)));
        } catch (SourceUnavailable) {
            return new MapIsSilent();
        }
    }
}
