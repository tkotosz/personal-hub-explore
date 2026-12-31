<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ShowOnSite\Data\PlacesOnSite;
use App\Application\ShowOnSite\ShowOnSite;
use App\Application\ShowSitePlaces\Data\ShownSitePlaces;
use App\Application\ShowSitePlaces\Data\SitePlacesQuery;
use App\Application\ShowSitePlaces\ShowSitePlaces;
use Closure;
use DateTimeZone;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The fields of the admin subgraph about the places on the owner's site. */
final readonly class SiteFields
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @return array<string, Closure> */
    public function resolvers(): array
    {
        return [
            'Query.sitePlaces' => fn (): array => self::places(
                $this->pipelines->run(ShowSitePlaces::class, new SitePlacesQuery()),
            ),
            'Mutation.showSitePlaces' => fn (mixed $root, array $args): array => [
                'sitePlaces' => self::places($this->pipelines->run(
                    ShowOnSite::class,
                    new PlacesOnSite(($args['isShown'] ?? null) === true),
                )),
                'userErrors' => [],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function places(ShownSitePlaces|BrokenPipe $shown): array
    {
        if ($shown instanceof BrokenPipe) {
            throw new RuntimeException('The places on the site broke', 0, $shown->exception);
        }

        return [
            'isShown' => $shown->state !== null,
            'countryCount' => $shown->state->countries ?? 0,
            'townCount' => $shown->state->towns ?? 0,
            'summitCount' => $shown->state->summits ?? 0,
            'renewedAt' => $shown->state?->madeAt?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }
}
