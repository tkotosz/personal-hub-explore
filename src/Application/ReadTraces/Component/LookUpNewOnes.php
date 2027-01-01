<?php

declare(strict_types=1);

namespace App\Application\ReadTraces\Component;

use App\Application\ReadTraces\Data\ReadDueTraces;
use App\Application\ReadTraces\Data\TracesRead;
use App\Application\SiteLayer;
use App\Domain\Borders;
use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\MapReadings;
use App\Domain\Peaks;
use App\Domain\PlaceFinder;
use App\Domain\RecordingUnavailable;
use App\Domain\Regions;
use App\Domain\Seen;
use App\Domain\SimplerLine;
use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\SourceReadings;
use App\Domain\SourceUnavailable;
use App\Domain\SummitFinder;
use App\Domain\SummitVisit;
use App\Domain\TownFinder;
use App\Domain\Trace;
use App\Domain\TraceSource;
use App\Domain\Visits;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * All of a source read, and each trace looked up that is new, changed, or was looked up before a border or a peak
 * changed. Its positions are not kept, so after such a change all of it is read again; that waits until no
 * country's regions, towns or peaks are about to come. What the source has no more is forgotten, but only after all of
 * it was read.
 *
 * What was nowhere is kept too, without a visit: an activity that is not kept is one that was not looked up yet.
 *
 * All of it can take hours after a border changed. What the owner keeps off their site, and what turned out to be
 * virtual, does not wait for that: it is noted, and the places there made anew, before the first recording is asked for
 * and every few minutes from then on.
 */
final readonly class LookUpNewOnes
{
    /** Kept together. The recording of each activity is asked for on its own, so few are lost when one fails. */
    private const int PHOTOS_AT_ONCE = 500;
    private const int ACTIVITIES_AT_ONCE = 25;
    /** With more recordings that cannot be read it is their service that fails, not a file. */
    private const int MOST_NOT_READ = 5;
    /** How exact a route is for the regions: what has their borders within meters needs no more. */
    private const float REGIONS_METERS = 10.0;

    public function __construct(
        private TraceSource $source,
        private SourceReadings $readings,
        private Visits $visits,
        private Regions $regions,
        private Peaks $peaks,
        private MapReadings $mapReadings,
        private Borders $borders,
        private PlaceFinder $finder,
        private TownFinder $townFinder,
        private SummitFinder $summitFinder,
        private SiteLayer $site,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ReadDueTraces $command): TracesRead
    {
        $source = $command->source;
        $reading = $this->readings->of($source);
        $borders = $this->borders->version();
        // while more is about to come, new borders are no reason to read it all again
        $wanted = $this->mapReadings->isMoreComingAt($this->clock->now()) ? $reading->borders : $borders;
        if (!$reading->isDueAt($this->clock->now(), $wanted)) {
            return new TracesRead();
        }
        try {
            $version = $source === Source::Photo
                ? $this->source->photosVersion()
                : SourceReading::WITH_OFF_SITE;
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
        $toGonePeaks = $this->visits->toPeaks($source, $this->peaks->gone());
        $lookedUp = $notRead = 0;
        $seen = $missing = [];
        $traces = $this->source->all($source);
        // never asked for yet: nothing is on the owner's site then
        $notedAt = $this->readings->of(Source::Activity)->askedAt ?? $this->clock->now();
        if ($source === Source::Activity) {
            $traces = iterator_to_array($traces, false);
            $notedAt = $this->note($traces);
        }
        foreach ($traces as $trace) {
            $notedAt = $this->noteWhenDue($notedAt);
            unset($gone[$trace->id]);
            $fingerprint = $trace->fingerprint($borders);
            if (in_array($known[$trace->id] ?? null, [$fingerprint, $trace->fingerprint($wanted)], true)) {
                continue;
            }
            try {
                $lines = $this->linesOf($trace);
            } catch (RecordingUnavailable $unavailable) {
                if (++$notRead > self::MOST_NOT_READ) {
                    throw new SourceUnavailable('Too many recordings could not be read.', $unavailable);
                }
                continue;
            }
            if ($lines === null) {
                continue;
            }
            // a virtual one never was on a peak, also not on one the map has no more
            $before = $trace->isVirtual() ? [] : $toGonePeaks[$trace->id] ?? [];
            $seen[] = $this->lookUp($trace->withLines($lines), $fingerprint, $before, $missing);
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

        return new TracesRead($lookedUp, count($gone), $notRead);
    }

    /** @param list<Trace> $activities */
    private function note(array $activities): DateTimeImmutable
    {
        $this->visits->noteActivities($activities);
        $this->site->renewDue();

        return $this->clock->now();
    }

    /** @param DateTimeImmutable $notedAt when it was last known which activities may not be on the owner's site */
    private function noteWhenDue(DateTimeImmutable $notedAt): DateTimeImmutable
    {
        $now = $this->clock->now();
        if ($now < $notedAt->modify('+' . SourceReading::MINUTES_ACTIVITIES . ' minutes')) {
            return $notedAt;
        }
        try {
            return $this->note(array_values([...$this->source->all(Source::Activity)]));
        } catch (SourceUnavailable) {
            // no reason to stop what is being read, which may be the photos: asked again a few minutes later
            return $now;
        }
    }

    /**
     * @return ?list<list<array{0: float, 1: float, 2: int, 3?: ?float}>> null: not yet
     * @throws RecordingUnavailable
     * @throws SourceUnavailable
     */
    private function linesOf(Trace $trace): ?array
    {
        return match (true) {
            $trace->isVirtual() => [],
            $trace->source === Source::Activity => $this->source->linesOf($trace->id),
            default => $trace->lines,
        };
    }

    /**
     * @param list<SummitVisit> $toGonePeaks what it reached before that the map has no more
     * @param array<string, CountryCode> $missing the countries whose regions are needed, by code: more are added
     */
    private function lookUp(Trace $trace, string $fingerprint, array $toGonePeaks, array &$missing): Seen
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
            $this->summitFinder->find($trace->lines, $toGonePeaks),
        );
    }
}
