<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\IgnoreSummitPhotos\Data\PhotosOnSummit;
use App\Application\IgnoreSummitPhotos\IgnoreSummitPhotos;
use App\Application\ShowExploredSummits\Data\ExploredSummitsQuery;
use App\Application\ShowExploredSummits\ShowExploredSummits;
use App\Domain\ExploredSummit;
use App\Domain\NoSuchPlace;
use Closure;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The fields of the subgraph about the summits the owner was on, by an activity or a photo. */
final readonly class ExploredSummitFields
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @return array<string, Closure> */
    public function resolvers(): array
    {
        return [
            'Query.exploreSummits' => fn (): array => $this->summits(new ExploredSummitsQuery()),
            'Query.exploreSummit' => fn (mixed $root, array $args): ?array => $this->summits(
                new ExploredSummitsQuery(self::id($args)),
            )[0] ?? null,
            'Mutation.ignoreSummitPhotos' => fn (mixed $root, array $args): array => $this->ignore(
                new PhotosOnSummit(self::id($args), ($args['ignore'] ?? true) === true),
            ),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function summits(ExploredSummitsQuery $query): array
    {
        $shown = $this->pipelines->run(ShowExploredSummits::class, $query);
        if ($shown instanceof BrokenPipe) {
            throw new RuntimeException('The summits could not be read', 0, $shown->exception);
        }

        return array_map(self::summit(...), $shown->summits);
    }

    /** @return array<string, mixed> */
    private function ignore(PhotosOnSummit $command): array
    {
        $result = $this->pipelines->run(IgnoreSummitPhotos::class, $command);
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException('What you said could not be kept', 0, $result->exception);
        }

        return $result instanceof NoSuchPlace
            ? ['summit' => null, 'userErrors' => [
                ['path' => ['id'], 'code' => 'NOT_FOUND', 'message' => 'There is no such summit.'],
            ]]
            : ['summit' => self::summit($result), 'userErrors' => []];
    }

    /** @return array<string, mixed> */
    private static function summit(ExploredSummit $summit): array
    {
        return [
            ...SummitFields::peak($summit->peak),
            'reached' => $summit->isReached(),
            'ignoresPhotos' => $summit->ignoresPhotos,
            'dayCount' => count($summit->days),
            'activityCount' => $summit->activityCount(),
            'photoCount' => $summit->photoCount(),
            'firstDay' => $summit->firstDay()?->asString(),
            'lastDay' => $summit->lastDay()?->asString(),
            'days' => static fn (mixed $root, array $args): array => [
                'nodes' => array_map(DayFields::of(...), array_slice(
                    $summit->days,
                    self::number($args, 'offset'),
                    self::number($args, 'first'),
                )),
                'totalCount' => count($summit->days),
            ],
        ];
    }

    /** @param array<array-key, mixed> $args */
    private static function id(array $args): string
    {
        return is_string($args['id'] ?? null) ? $args['id'] : '';
    }

    /** @param array<array-key, mixed> $args */
    private static function number(array $args, string $name): int
    {
        return is_int($args[$name] ?? null) ? max(0, $args[$name]) : 0;
    }
}
