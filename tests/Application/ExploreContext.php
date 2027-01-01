<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FilterInput;
use App\Application\MarkPlace\Data\PlaceToMark;
use App\Application\MarkPlace\MarkPlace;
use App\Application\ReadPeaks\Data\PeaksRead;
use App\Application\ReadPeaks\Data\ReadDuePeaks;
use App\Application\ReadPeaks\ReadPeaks;
use App\Application\ReadRegions\Data\ReadDueRegions;
use App\Application\ReadRegions\Data\RegionsRead;
use App\Application\ReadRegions\ReadRegions;
use App\Application\ReadTowns\Data\ReadDueTowns;
use App\Application\ReadTowns\Data\TownsRead;
use App\Application\ReadTowns\ReadTowns;
use App\Application\ReadTraces\Data\ReadDueTraces;
use App\Application\ReadTraces\Data\TracesRead;
use App\Application\ReadTraces\ReadTraces;
use App\Domain\Countries;
use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\Mark;
use App\Domain\NoSuchPlace;
use App\Domain\Regions;
use App\Domain\Source;
use App\Domain\Trace;
use App\Infrastructure\InMemory\InMemoryRegionSource;
use App\Infrastructure\InMemory\InMemoryTraceSource;
use App\Tests\Support\InventedWorld;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps more than one feature uses: the time, what the owner did in the invented world, what the hub reads. */
final class ExploreContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Countries $countries,
        private readonly Regions $regions,
        private readonly InMemoryTraceSource $source,
        private readonly InMemoryRegionSource $map,
        private readonly TestClock $clock,
        private readonly LastResult $last,
    ) {
    }

    #[Given('it is :time in UTC')]
    public function itIs(string $time): void
    {
        $this->clock->set("{$time}Z");
    }

    #[When(':count minute(s) pass(es)')]
    public function minutesPass(int $count): void
    {
        $this->clock->pass($count * 60);
    }

    #[When(':count day(s) pass(es)')]
    public function daysPass(int $count): void
    {
        $this->clock->pass($count * 86400);
    }

    /** It takes an hour. */
    #[Given('an activity :id, :sport, from :from to :to on :day')]
    public function anActivity(string $id, string $sport, string $from, string $to, string $day): void
    {
        $start = self::noon($day)->getTimestamp();
        $route = [[...InventedWorld::place($from), $start], [...InventedWorld::place($to), $start + 3600]];
        $this->source->traces[$id] = new Trace(
            Source::Activity,
            $id,
            self::noon($day),
            $sport,
            [$route],
            "$from $to",
            self::noon($day)->modify('+1 hour'),
        );
    }

    #[Given('an activity :id, :sport, in :one and after a pause in :other on :day')]
    public function anActivityWithAPause(string $id, string $sport, string $one, string $other, string $day): void
    {
        $start = self::noon($day)->getTimestamp();
        $lines = [[[...InventedWorld::place($one), $start]], [[...InventedWorld::place($other), $start + 3600]]];
        $this->source->traces[$id] = new Trace(Source::Activity, $id, self::noon($day), $sport, $lines);
    }

    #[Given('an indoor activity :id, :sport')]
    public function anIndoorActivity(string $id, string $sport): void
    {
        $this->source->traces[$id] = new Trace(Source::Activity, $id, self::noon('2026-05-01'), $sport, []);
    }

    #[Given('a photo :id in :place on :day')]
    public function aPhoto(string $id, string $place, string $day): void
    {
        $lines = [[[...InventedWorld::place($place), self::noon($day)->getTimestamp()]]];
        $this->source->traces[$id] = new Trace(Source::Photo, $id, self::noon($day), null, $lines);
    }

    #[Given(':count photos in :place on :day')]
    public function photos(int $count, string $place, string $day): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->aPhoto("{$day} {$i}", $place, $day);
        }
    }

    #[When('the source stops answering')]
    public function theSourceStopsAnswering(): void
    {
        $this->source->answers = false;
    }

    #[When('the map stops answering')]
    public function theMapStopsAnswering(): void
    {
        $this->map->answers = false;
    }

    #[Given('the regions are known')]
    public function theRegionsAreKnown(): void
    {
        $this->regions->want(array_map(
            static fn (Country $country): CountryCode => $country->code,
            $this->countries->all(),
        ));
        $this->readAllRegions();
    }

    #[Given('the regions of :one and :other are wanted')]
    public function theRegionsAreWanted(string $one, string $other): void
    {
        $this->regions->want([
            CountryCode::fromTrusted(InventedWorld::idOf($one)),
            CountryCode::fromTrusted(InventedWorld::idOf($other)),
        ]);
    }

    #[Then('the regions of :country are asked for')]
    public function theRegionsAreAskedFor(string $country): void
    {
        $asked = array_map(
            static fn (object $reading): string => $reading->country->asString(),
            $this->regions->readings(),
        );
        Assert::same($asked, [InventedWorld::idOf($country)]);
    }

    #[When('the hub reads the regions')]
    public function readAllRegions(): void
    {
        do {
            $read = $this->pipelines->run(ReadRegions::class, new ReadDueRegions());
            Assert::isInstanceOf($read, RegionsRead::class);
        } while ($read->country !== null && $read->problem === null);
    }

    #[When('the hub reads the towns')]
    public function theHubReadsTheTowns(): void
    {
        do {
            $read = $this->pipelines->run(ReadTowns::class, new ReadDueTowns());
            Assert::isInstanceOf($read, TownsRead::class);
        } while ($read->country !== null && $read->problem === null);
    }

    #[When('the hub reads the peaks')]
    public function theHubReadsThePeaks(): void
    {
        do {
            $read = $this->pipelines->run(ReadPeaks::class, new ReadDuePeaks());
            Assert::isInstanceOf($read, PeaksRead::class);
        } while ($read->country !== null && $read->problem === null);
    }

    #[Given('the map is known')]
    public function theMapIsKnown(): void
    {
        $this->theTownsAreKnown();
        $this->theHubReadsThePeaks();
    }

    #[Given('the towns are known')]
    public function theTownsAreKnown(): void
    {
        $this->theRegionsAreKnown();
        $this->theHubReadsTheTowns();
    }

    #[When('the hub reads the next regions')]
    public function theHubReadsTheNextRegions(): void
    {
        $this->map->asked = [];
        Assert::isInstanceOf($this->pipelines->run(ReadRegions::class, new ReadDueRegions()), RegionsRead::class);
    }

    #[When('the hub reads the photos')]
    public function theHubReadsThePhotos(): void
    {
        $this->read(Source::Photo);
    }

    #[When('the hub reads the activities')]
    public function theHubReadsTheActivities(): void
    {
        $this->read(Source::Activity);
    }

    /** Until nothing is left to read: what is found asks for regions, and they decide where it was. */
    #[When('everything is read')]
    public function everythingIsRead(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->theHubReadsTheActivities();
            $this->theHubReadsThePhotos();
            $this->readAllRegions();
            $this->theHubReadsTheTowns();
            $this->theHubReadsThePeaks();
        }
    }

    #[Given('the owner said that they were in :place')]
    #[When('the owner says that they were in :place')]
    public function theOwnerWasIn(string $place): void
    {
        $this->mark(new PlaceToMark(InventedWorld::idOf($place), true));
    }

    #[Given('the owner said that they were in :place in :year')]
    public function theOwnerWasInThatYear(string $place, int $year): void
    {
        $this->mark(new PlaceToMark(InventedWorld::idOf($place), true, $year));
    }

    #[Given('the owner said that they were not in :place')]
    #[When('the owner says that they were not in :place')]
    public function theOwnerWasNotIn(string $place): void
    {
        $this->mark(new PlaceToMark(InventedWorld::idOf($place), false));
    }

    #[Then('there is no such place')]
    public function thereIsNoSuchPlace(): void
    {
        Assert::isInstanceOf($this->last->value, NoSuchPlace::class);
    }

    /** The filters of the steps "by …". */
    public static function filterBy(string $source): FilterInput
    {
        return new FilterInput($source === 'photos' ? Source::Photo : Source::Activity);
    }

    private function mark(PlaceToMark $command): void
    {
        Assert::isInstanceOf($this->pipelines->run(MarkPlace::class, $command), Mark::class);
    }

    private function read(Source $source): void
    {
        $read = $this->pipelines->run(ReadTraces::class, new ReadDueTraces($source));
        Assert::isInstanceOf($read, TracesRead::class);
    }

    private static function noon(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable("{$day}T12:00:00Z");
    }
}
