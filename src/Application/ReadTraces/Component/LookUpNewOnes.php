<?php

declare(strict_types=1);

namespace App\Application\ReadTraces\Component;

use App\Application\ReadTraces\Data\ReadDueTraces;
use App\Application\ReadTraces\Data\TracesRead;
use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\PlaceFinder;
use App\Domain\RegionReading;
use App\Domain\Regions;
use App\Domain\Seen;
use App\Domain\SimplerLine;
use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\SourceReadings;
use App\Domain\SourceUnavailable;
use App\Domain\TownFinder;
use App\Domain\TownReading;
use App\Domain\TownReadings;
use App\Domain\Towns;
use App\Domain\Trace;
use App\Domain\TraceSource;
use App\Domain\Visits;
use Psr\Clock\ClockInterface;

/**
 * All of a source read, and each trace looked up that is new, changed, or was looked up in other borders. Its
 * positions are not kept, so when the borders changed all of it is read again; that waits until no country's
 * regions or towns are about to come. What the source has no more is forgotten, but only after all of it was read.
 *
 * What was nowhere is kept too, without a visit: an activity that is not kept is one that was not looked up yet.
 */
final readonly class LookUpNewOnes
{
    /** Kept together. The recording of each activity is asked for on its own, so few are lost when one fails. */
    private const int PHOTOS_AT_ONCE = 500;
    private const int ACTIVITIES_AT_ONCE = 25;
    /** How exact a route is for the regions: what has their borders within meters needs no more. */
    private const float REGIONS_METERS = 10.0;

    public function __construct(
        private TraceSource $source,
        private SourceReadings $readings,
        private Visits $visits,
        private Regions $regions,
        private Towns $towns,
        private TownReadings $townReadings,
        private PlaceFinder $finder,
        private TownFinder $townFinder,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReadDueTraces $command): TracesRead
    {
        $source = $command->source;
        $reading = $this->readings->of($source);
        $borders = trim($this->regions->version() . ' ' . $this->towns->version());
        $isWaiting = array_any(
            $this->regions->readings(),
            static fn (RegionReading $regions): bool => $regions->isComing(),
        ) || array_any(
            $this->townReadings->all(),
            static fn (TownReading $towns): bool => $towns->isComing(),
        );
        // while they are about to come, new borders are no reason to read it all again
        $wanted = $isWaiting ? $reading->borders : $borders;
        if (!$reading->isDueAt($this->clock->now(), $wanted)) {
            return new TracesRead();
        }
        try {
            $version = $source === Source::Photo ? $this->source->photosVersion() : '';
            if ($source === Source::Photo && $reading->hasNothingNew($wanted, $version)) {
                $this->readings->keep($reading->unchanged($this->clock->now()));

                return new TracesRead();
            }

            return $this->read($reading, $wanted, $borders, $version);
        } catch (SourceUnavailable $unavailable) {
            $this->readings->keep($reading->failed($this->clock->now(), $unavailable->getMessage()));

            return new TracesRead(problem: $unavailable->getMessage());
        }
    }

    /** @param string $wanted the borders in which what is known is still right; the rest is looked up in `$borders` */
    private function read(SourceReading $reading, string $wanted, string $borders, string $version): TracesRead
    {
        $source = $reading->source;
        $atOnce = $source === Source::Activity ? self::ACTIVITIES_AT_ONCE : self::PHOTOS_AT_ONCE;
        $known = $gone = $this->visits->fingerprints($source);
        $lookedUp = 0;
        $seen = $missing = [];
        foreach ($this->source->all($source) as $trace) {
            unset($gone[$trace->id]);
            $fingerprint = $trace->fingerprint($borders);
            if (in_array($known[$trace->id] ?? null, [$fingerprint, $trace->fingerprint($wanted)], true)) {
                continue;
            }
            $lines = $this->linesOf($trace);
            if ($lines === null) {
                continue;
            }
            $seen[] = $this->lookUp($trace->withLines($lines), $fingerprint, $missing);
            ++$lookedUp;
            if (count($seen) === $atOnce) {
                $this->visits->keep($seen);
                $seen = [];
            }
        }
        $this->visits->keep($seen);
        $this->visits->forget($source, array_map(strval(...), array_keys($gone)));
        $this->regions->want(array_values($missing));
        $this->readings->keep($reading->done($this->clock->now(), $wanted, $version));

        return new TracesRead($lookedUp, count($gone));
    }

    /** @return ?list<list<array{float, float, int}>> null: not yet */
    private function linesOf(Trace $trace): ?array
    {
        return match (true) {
            $trace->isVirtual() => [],
            $trace->source === Source::Activity => $this->source->linesOf($trace->id),
            default => $trace->lines,
        };
    }

    /** @param array<string, CountryCode> $missing the countries whose regions are needed, by code: more are added */
    private function lookUp(Trace $trace, string $fingerprint, array &$missing): Seen
    {
        $points = array_merge(...array_map(
            static fn (array $line): array => SimplerLine::of($line, self::REGIONS_METERS),
            $trace->lines,
        ));
        $found = $this->finder->find($points);
        foreach ($found->missing as $country) {
            $missing[$country->asString()] = $country;
        }

        return new Seen(
            $trace->source,
            $trace->id,
            $fingerprint,
            $trace->sport,
            $trace->at,
            Day::at($trace->at, $points[0][1] ?? 0.0),
            $found->visits,
            $this->townFinder->find($trace->lines),
        );
    }
}
