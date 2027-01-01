<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ShowPublicPlaces\Data\PublicPlacesQuery;
use App\Application\ShowPublicPlaces\ShowPublicPlaces;
use App\Domain\SiteArea;
use App\Domain\SiteSummit;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The public GraphQL subgraph (`schema/public.graphql`): what everyone may read. It runs one use case, which reads the
 * copy made for the owner's site; every field is written here by hand.
 */
final class PublicSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/public.graphql'),
            resolvers: ['Query.publicPlaces' => fn (): ?array => $this->places()],
        );
    }

    /** @return ?array<string, mixed> */
    private function places(): ?array
    {
        $shown = $this->pipelines->run(ShowPublicPlaces::class, new PublicPlacesQuery());
        if ($shown instanceof BrokenPipe) {
            throw new RuntimeException('The places could not be read', 0, $shown->exception);
        }
        $places = $shown->places;

        return $places === null ? null : [
            'countryCount' => count($places->countries),
            'townCount' => count($places->towns),
            'summitCount' => count($places->summits),
            'countries' => array_map(self::area(...), $places->countries),
            'regions' => array_map(self::area(...), $places->regions),
            'towns' => array_map(self::area(...), $places->towns),
            'summits' => array_map(static fn (SiteSummit $summit): array => [
                'name' => $summit->name,
                'isPass' => $summit->isPass,
                'elevationMeters' => $summit->elevation,
                'latitude' => $summit->latitude,
                'longitude' => $summit->longitude,
            ], $places->summits),
        ];
    }

    /** @return array<string, mixed> */
    private static function area(SiteArea $area): array
    {
        return ['name' => $area->name, 'strength' => $area->strength, 'shape' => $area->shape];
    }
}
