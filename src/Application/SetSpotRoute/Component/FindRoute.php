<?php

declare(strict_types=1);

namespace App\Application\SetSpotRoute\Component;

use App\Application\FindSpot;
use App\Application\SetSpotRoute\Data\FoundRoute;
use App\Application\SetSpotRoute\Data\RouteToSet;
use App\Domain\EncodedLine;
use App\Domain\InvalidValue;
use App\Domain\MapId;
use App\Domain\MapIsSilent;
use App\Domain\MapRoutes;
use App\Domain\NoSuchSpot;
use App\Domain\Route;
use App\Domain\SourceUnavailable;
use App\Domain\TrackFiles;
use App\Domain\WebAddress;

/** The line, from where the owner says it is. */
final readonly class FindRoute
{
    private const int MOST_ROUTES = 50;
    private const int MOST_STOPS = 50;

    public function __construct(private FindSpot $find, private MapRoutes $map, private TrackFiles $files)
    {
    }

    public function __invoke(RouteToSet $command): FoundRoute|InvalidValue|NoSuchSpot|MapIsSilent
    {
        $spot = $this->find->by($command->id);
        if ($spot instanceof NoSuchSpot) {
            return $spot;
        }
        $given = array_filter(
            [$command->lines, $command->gpxUrl, $command->mapIds, $command->stops],
            static fn (array|string|null $one): bool => $one !== null,
        );
        $route = match (true) {
            count($given) !== 1 => new InvalidValue('lines', 'ONE_OF', 'Give one of lines, gpxUrl, mapIds and stops.'),
            $command->lines !== null
                => Route::along(array_map(EncodedLine::read(...), $command->lines), 'lines'),
            $command->gpxUrl !== null => $this->inFile($command->gpxUrl),
            $command->mapIds !== null => $this->inMap($command->mapIds),
            count($command->stops ?? []) > self::MOST_STOPS
                => new InvalidValue('stops', 'TOO_MANY', sprintf('At most %d stops.', self::MOST_STOPS)),
            default => Route::through($command->stops ?? [], 'stops'),
        };

        return $route instanceof Route ? new FoundRoute($spot->id, $route) : $route;
    }

    private function inFile(string $url): Route|InvalidValue
    {
        $address = WebAddress::from($url, 'gpxUrl');
        if ($address instanceof InvalidValue) {
            return $address;
        }
        try {
            return Route::along($this->files->read($address), 'gpxUrl');
        } catch (SourceUnavailable) {
            return new InvalidValue('gpxUrl', 'UNAVAILABLE', 'There was no file to get at this address.');
        }
    }

    /** @param list<string> $ids */
    private function inMap(array $ids): Route|InvalidValue|MapIsSilent
    {
        if ($ids === [] || count($ids) > self::MOST_ROUTES) {
            return new InvalidValue('mapIds', 'INVALID', sprintf('Give 1 to %d routes.', self::MOST_ROUTES));
        }
        $routes = [];
        foreach ($ids as $index => $id) {
            $route = MapId::from($id);
            if (!$route instanceof MapId || !$route->isRelation()) {
                return new InvalidValue("mapIds.$index", 'INVALID', 'A route in the map is such as relation/123.');
            }
            $routes[] = $route;
        }
        try {
            return Route::along($this->map->lines($routes), 'mapIds');
        } catch (SourceUnavailable) {
            return new MapIsSilent();
        }
    }
}
