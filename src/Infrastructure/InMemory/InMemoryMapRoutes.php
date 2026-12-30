<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Area;
use App\Domain\MapRoutes;
use App\Domain\RouteOnMap;
use App\Domain\SourceUnavailable;

/** The routes in a map a test makes up. */
final class InMemoryMapRoutes implements MapRoutes
{
    /** @var list<RouteOnMap> */
    public array $routes = [];

    /** @var array<string, list<list<array{float, float}>>> by the id of the route */
    public array $lines = [];

    public bool $answers = true;

    public function find(string $words, Area $area): array
    {
        $this->mustAnswer();

        return array_values(array_filter(
            $this->routes,
            static fn (RouteOnMap $route): bool => $route->area->overlaps($area)
                && str_contains(strtolower("$route->name $route->ref"), strtolower($words)),
        ));
    }

    public function lines(array $ids): array
    {
        $this->mustAnswer();
        $lines = [];
        foreach ($ids as $id) {
            $lines = [...$lines, ...$this->lines[$id->asString()] ?? []];
        }

        return $lines;
    }

    private function mustAnswer(): void
    {
        if (!$this->answers) {
            throw new SourceUnavailable('The map does not answer.');
        }
    }
}
