<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ShowPeaks\Data\PeaksQuery;
use App\Application\ShowPeaks\ShowPeaks;
use App\Application\ShowSummits\Data\SummitsQuery;
use App\Application\ShowSummits\ShowSummits;
use App\Application\ShowSummitsStatus\Data\SummitsStatusQuery;
use App\Application\ShowSummitsStatus\ShowSummitsStatus;
use App\Domain\Peak;
use App\Domain\Summit;
use App\Domain\SummitReached;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The fields of the subgraph about the summits activities reached, each resolved by running a use case. */
final readonly class SummitFields
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @return array<string, Closure> */
    public function resolvers(): array
    {
        return [
            'Query.summits' => fn (): array => array_map(self::summit(...), $this->summits()),
            'Query.peaks' => fn (mixed $root, array $args): array => $this->peaks(
                is_string($args['country'] ?? null) ? $args['country'] : '',
            ),
            'Query.summitsStatus' => fn (): array => $this->status(),
        ];
    }

    /**
     * The summits an activity reached, or several did.
     *
     * @param list<SummitReached> $visits
     * @return list<array<string, mixed>>
     */
    public function reached(array $visits): array
    {
        $summits = null;
        $of = function (Peak $peak) use (&$summits): array {
            // all of them are read at once, for the first one whose other visits are asked for
            $summits ??= $this->summits();
            $summit = array_find($summits, static fn (Summit $one): bool => $one->peak->id->equals($peak->id));

            return $summit === null ? throw new RuntimeException('There is no such summit') : self::summit($summit);
        };

        return array_map(static fn (SummitReached $visit): array => [
            'summit' => [
                ...self::peak($visit->peak),
                'visitCount' => static fn (): mixed => $of($visit->peak)['visitCount'],
                'firstVisitAt' => static fn (): mixed => $of($visit->peak)['firstVisitAt'],
                'lastVisitAt' => static fn (): mixed => $of($visit->peak)['lastVisitAt'],
                'visits' => static fn (): mixed => $of($visit->peak)['visits'],
            ],
            ...self::visit($visit),
        ], $visits);
    }

    /** @return list<Summit> */
    private function summits(): array
    {
        $shown = $this->pipelines->run(ShowSummits::class, new SummitsQuery());

        return $shown instanceof BrokenPipe ? throw self::failure($shown) : $shown->summits;
    }

    /** @return list<array<string, mixed>> */
    private function peaks(string $country): array
    {
        $shown = $this->pipelines->run(ShowPeaks::class, new PeaksQuery($country));
        if ($shown instanceof BrokenPipe) {
            throw self::failure($shown);
        }

        return array_map(
            static fn (array $one): array => [...self::peak($one[0]), 'isReached' => $one[1]],
            $shown->peaks,
        );
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $status = $this->pipelines->run(ShowSummitsStatus::class, new SummitsStatusQuery());
        if ($status instanceof BrokenPipe) {
            throw self::failure($status);
        }

        return [
            'countries' => array_map(static fn (array $one): array => [
                'country' => $one[0]->asString(),
                'peaks' => $one[1],
                'refreshedAt' => self::time($one[2]),
            ], $status->countries),
            'activitiesWithoutPeaksAround' => array_map(
                static fn (string $id): array => ['id' => $id],
                $status->elsewhere,
            ),
        ];
    }

    /** @return array<string, mixed> */
    private static function summit(Summit $summit): array
    {
        return [
            ...self::peak($summit->peak),
            'visitCount' => count($summit->visits),
            'firstVisitAt' => self::time($summit->firstVisitAt()),
            'lastVisitAt' => self::time($summit->lastVisitAt()),
            'visits' => array_map(static fn (SummitReached $visit): array => [
                'activity' => ['id' => $visit->activity],
                ...self::visit($visit),
            ], $summit->visits),
        ];
    }

    /** @return array<string, mixed> */
    private static function peak(Peak $peak): array
    {
        return [
            'id' => $peak->id->asString(),
            'kind' => strtoupper($peak->kind->value),
            'name' => $peak->name,
            'elevationMeters' => $peak->elevation,
            'latitude' => $peak->position->latitude,
            'longitude' => $peak->position->longitude,
        ];
    }

    /** @return array<string, mixed> */
    private static function visit(SummitReached $visit): array
    {
        return [
            'reachedAt' => self::time($visit->at),
            'distanceMeters' => $visit->meters,
            'isFirst' => $visit->isFirst,
        ];
    }

    private static function failure(BrokenPipe $why): RuntimeException
    {
        return new RuntimeException('The summits could not be read', 0, $why->exception);
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
