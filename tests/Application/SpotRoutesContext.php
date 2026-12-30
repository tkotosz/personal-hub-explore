<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RemoveSpotRoute\Data\RouteToRemove;
use App\Application\RemoveSpotRoute\RemoveSpotRoute;
use App\Application\SearchRoutes\Data\RouteQuery;
use App\Application\SearchRoutes\Data\RoutesFound;
use App\Application\SearchRoutes\SearchRoutes;
use App\Application\SetSpotRoute\Data\RouteToSet;
use App\Application\SetSpotRoute\SetSpotRoute;
use App\Application\ShowNear\Data\NearQuery;
use App\Application\ShowNear\Data\NearSpot;
use App\Application\ShowNear\Data\NearSpots;
use App\Application\ShowNear\ShowNear;
use App\Application\ShownSpot;
use App\Domain\Area;
use App\Domain\EncodedLine;
use App\Domain\MapId;
use App\Domain\Route;
use App\Domain\RouteOnMap;
use App\Domain\Spot;
use App\Domain\Spots;
use App\Infrastructure\InMemory\InMemoryMapRoutes;
use App\Infrastructure\InMemory\InMemoryTrackFiles;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the use cases about the routes of spots: SetSpotRoute and RemoveSpotRoute
 * (features/set_spot_route.feature), ShowNear (features/show_near.feature) and SearchRoutes
 * (features/search_routes.feature).
 */
final class SpotRoutesContext implements Context
{
    private const string NOTHING = '00000000-0000-4000-8000-000000000000';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Spots $spots,
        private readonly InMemoryMapRoutes $map,
        private readonly InMemoryTrackFiles $files,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the file :url goes from :start to :end')]
    public function theFileGoes(string $url, string $start, string $end): void
    {
        $this->files->files[$url] = [self::line($start, $end)];
    }

    #[Given('/^the map has the route "([^"]+)" from "([^"]+)" to "([^"]+)"$/')]
    public function theMapHasTheLine(string $id, string $start, string $end): void
    {
        $this->map->lines[$id] = [self::line($start, $end)];
    }

    #[Given('/^the map has the route "([^"]+)", "([^"]+)", from "([^"]+)" to "([^"]+)"$/')]
    public function theMapHasTheRoute(string $id, string $name, string $start, string $end): void
    {
        $area = Area::around([InventedWorld::place($start), InventedWorld::place($end)]);
        $route = new RouteOnMap(MapId::fromTrusted($id), $name, null, 'bicycle', $start, $end, $area);
        $this->map->routes[] = $route;
    }

    #[Given('the map does not answer about routes')]
    public function theMapDoesNotAnswer(): void
    {
        $this->map->answers = false;
    }

    #[Given('the owner said that :name goes through :stops')]
    public function theOwnerSaidItGoesThrough(string $name, string $stops): void
    {
        $this->theOwnerSaysItGoesThrough($name, $stops);
        Assert::isInstanceOf($this->last->value, ShownSpot::class);
    }

    #[Given('/^the owner gave "([^"]+)" no route$/')]
    public function theOwnerGaveNone(string $name): void
    {
        Assert::null($this->spot($name)->route);
    }

    #[Given('/^the owner gave "([^"]+)" (a line|stops) from "([^"]+)" to "([^"]+)"$/')]
    public function theOwnerGave(string $name, string $what, string $start, string $end): void
    {
        if ($what === 'stops') {
            $this->theOwnerSaysItGoesThrough($name, "$start, $end");
        } else {
            $this->theOwnerGivesALine($name, $start, $end);
        }
        Assert::isInstanceOf($this->last->value, ShownSpot::class);
    }

    #[When('/^the owner gives "([^"]+)" the route of the file "([^"]+)"$/')]
    public function theOwnerGivesAFile(string $name, string $url): void
    {
        $this->set(new RouteToSet($this->idOf($name), gpxUrl: $url));
    }

    #[When('/^the owner gives "([^"]+)" the line from "([^"]+)" to "([^"]+)"$/')]
    public function theOwnerGivesALine(string $name, string $start, string $end): void
    {
        $this->set(new RouteToSet($this->idOf($name), lines: [EncodedLine::of(self::line($start, $end))]));
    }

    #[When('/^the owner gives "([^"]+)" the routes "([^"]+)" of the map$/')]
    public function theOwnerGivesRoutesOfTheMap(string $name, string $ids): void
    {
        $this->set(new RouteToSet($this->idOf($name), mapIds: explode(', ', $ids)));
    }

    #[When('the owner says that :name goes through :stops')]
    public function theOwnerSaysItGoesThrough(string $name, string $stops): void
    {
        $this->set(new RouteToSet($this->idOf($name), stops: self::line(...explode(', ', $stops))));
    }

    #[When('/^the owner gives "([^"]+)" (no route at all|a line (?:and|of|to) .+|the (?:file|map\'s) ".+"|none .+)$/')]
    #[When('/^the owner gives "([^"]+)" (one stop|51 stops)$/')]
    public function theOwnerGivesWhatIsNone(string $name, string $what): void
    {
        $id = $this->idOf($name);
        $given = explode('"', $what)[1] ?? '';
        $line = self::line('Northtown', 'Southtown');
        $this->files->files['https://example.com/empty.gpx'] = [];
        $this->set(match (true) {
            $what === 'no route at all' => new RouteToSet($id),
            $what === 'a line and stops' => new RouteToSet($id, lines: [EncodedLine::of($line)], stops: $line),
            $what === 'a line of one point' => new RouteToSet($id, lines: [EncodedLine::of([$line[0]])]),
            $what === 'a line to a latitude of 91'
                => new RouteToSet($id, lines: [EncodedLine::of([$line[0], [91.0, 21.0]])]),
            str_starts_with($what, 'the file') => new RouteToSet($id, gpxUrl: $given),
            str_starts_with($what, 'the map') => new RouteToSet($id, mapIds: [$given]),
            str_starts_with($what, 'none') => new RouteToSet($id, mapIds: []),
            $what === 'one stop' => new RouteToSet($id, stops: [$line[0]]),
            $what === '51 stops' => new RouteToSet($id, stops: array_fill(0, 51, $line[0])),
            default => throw new LogicException("What is $what?"),
        });
    }

    #[When('the owner gives a spot that does not exist a route')]
    public function theOwnerGivesNothingARoute(): void
    {
        $this->set(new RouteToSet(self::NOTHING, stops: self::line('Northtown', 'Southtown')));
    }

    #[When('the owner takes the route of :name away')]
    public function theOwnerTakesAway(string $name): void
    {
        $this->last->value = $this->pipelines->run(RemoveSpotRoute::class, new RouteToRemove($this->idOf($name)));
    }

    #[When('the owner takes the route of a spot that does not exist away')]
    public function theOwnerTakesNothingAway(): void
    {
        $this->last->value = $this->pipelines->run(RemoveSpotRoute::class, new RouteToRemove(self::NOTHING));
    }

    #[When('the owner looks what is within :kilometers kilometer(s) of :name')]
    public function theOwnerLooksAround(int $kilometers, string $name): void
    {
        $query = new NearQuery($this->idOf($name), $kilometers * 1000.0);
        $this->last->value = $this->pipelines->run(ShowNear::class, $query);
    }

    #[When('the owner looks what is near a spot that does not exist')]
    public function theOwnerLooksAroundNothing(): void
    {
        $this->last->value = $this->pipelines->run(ShowNear::class, new NearQuery(self::NOTHING, 1000.0));
    }

    #[When('the owner looks up the routes :words by :places')]
    public function theOwnerLooksUpRoutes(string $words, string $places): void
    {
        $near = array_map(static fn (string $place): array => match ($place) {
            'nowhere' => [NAN, NAN],
            'a pole' => [90.0, 0.0],
            default => InventedWorld::place($place),
        }, $places === '' ? [] : explode(', ', $places));
        $this->last->value = $this->pipelines->run(SearchRoutes::class, new RouteQuery($words, $near));
    }

    #[Then('/^the route goes from "([^"]+)" to "([^"]+)" and is (not )?exact$/')]
    public function theRouteGoes(string $start, string $end, string $not = ''): void
    {
        $route = $this->route();
        $lines = $route->points();
        $last = $lines[count($lines) - 1];
        Assert::same($lines[0][0], InventedWorld::place($start));
        Assert::same($last[count($last) - 1], InventedWorld::place($end));
        Assert::same($route->isExact, $not === '');
    }

    #[Then('the route is :kilometers kilometers long')]
    public function theRouteIsLong(int $kilometers): void
    {
        Assert::same((int) round($this->route()->meters / 1000), $kilometers);
    }

    #[Then('the route has :count lines')]
    public function theRouteHasLines(int $count): void
    {
        Assert::count($this->route()->lines, $count);
    }

    #[Then('the spot is at :place')]
    public function theSpotIsAt(string $place): void
    {
        $position = $this->shown()->position;
        Assert::same([$position->latitude, $position->longitude], InventedWorld::place($place));
    }

    #[Then('the spot has no route')]
    public function theSpotHasNoRoute(): void
    {
        Assert::null($this->shown()->route);
    }

    #[Then('/^"([^"]+)" has no route$/')]
    public function hasNoRoute(string $name): void
    {
        Assert::null($this->spot($name)->route);
    }

    #[Then('these are near:')]
    public function theseAreNear(TableNode $wanted): void
    {
        $found = $this->last->value;
        Assert::isInstanceOf($found, NearSpots::class);
        $kilometers = static fn (?float $meters): string
            => $meters === null ? '' : (string) round($meters / 1000, 1);
        Assert::same(array_map(static fn (NearSpot $spot): array => [
            'spot' => $spot->spot->spot->name->asString(),
            'kilometers' => $kilometers($spot->near->meters),
            'along' => $kilometers($spot->near->along),
            'along it' => $kilometers($spot->near->alongOther),
        ], $found->spots), $wanted->getHash());
    }

    #[Then('nothing is near')]
    public function nothingIsNear(): void
    {
        $found = $this->last->value;
        Assert::isInstanceOf($found, NearSpots::class);
        Assert::same($found->spots, []);
    }

    #[Then('the map gives the routes :ids')]
    public function theMapGivesTheRoutes(string $ids): void
    {
        $found = $this->last->value;
        Assert::isInstanceOf($found, RoutesFound::class);
        Assert::same(
            implode(', ', array_map(static fn (RouteOnMap $route): string => $route->id->asString(), $found->routes)),
            $ids,
        );
    }

    private function set(RouteToSet $route): void
    {
        $this->last->value = $this->pipelines->run(SetSpotRoute::class, $route);
    }

    /** @return non-empty-list<array{float, float}> */
    private static function line(string $start, string ...$further): array
    {
        return array_map(InventedWorld::place(...), [$start, ...array_values($further)]);
    }

    private function idOf(string $name): string
    {
        return $this->spot($name)->id->asString();
    }

    private function spot(string $name): Spot
    {
        return array_find($this->spots->all(), static fn (Spot $spot): bool => $spot->name->asString() === $name)
            ?? throw new LogicException("There is no spot $name");
    }

    /** The spot the last use case gave, and the same one that is kept. */
    private function shown(): Spot
    {
        $shown = $this->last->value;
        Assert::isInstanceOf($shown, ShownSpot::class);
        Assert::eq($this->spots->of($shown->spot->id), $shown->spot);

        return $shown->spot;
    }

    private function route(): Route
    {
        return $this->shown()->route ?? throw new LogicException('The spot has no route');
    }
}
