<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Source;
use App\Domain\SummitVisit;
use App\Domain\TownVisit;
use App\Domain\Trace;
use App\Domain\Visit;
use App\Domain\Visits;
use App\Infrastructure\InMemory\InMemoryTraceSource;
use App\Infrastructure\InMemory\InMemoryVisits;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Webmozart\Assert\Assert;

/** The steps of the ReadTraces use case (features/read_traces.feature). */
final class ReadTracesContext implements Context
{
    public function __construct(private readonly Visits $visits, private readonly InMemoryTraceSource $source)
    {
    }

    #[When('the activity :id is deleted')]
    #[When('the photo :id is deleted')]
    public function isDeleted(string $id): void
    {
        unset($this->source->traces[$id]);
    }

    #[When('the source answers again')]
    public function theSourceAnswersAgain(): void
    {
        $this->source->answers = true;
    }

    #[Given('the file of :id was not read yet')]
    public function theFileWasNotRead(string $id): void
    {
        $this->source->unread[] = $id;
    }

    #[When('the file of :id is read')]
    public function theFileIsRead(string $id): void
    {
        $this->source->unread = array_values(array_diff($this->source->unread, [$id]));
    }

    #[When('the recording of :id cannot be read')]
    public function theRecordingCannotBeRead(string $id): void
    {
        $this->source->broken[] = $id;
    }

    /** They come before those known so far, as the newest ones do. */
    #[Given(':count activities whose recordings cannot be read')]
    public function activitiesThatCannotBeRead(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $point = [...InventedWorld::place('Easttown'), 1_777_636_800 + $i * 86_400];
            $at = new DateTimeImmutable('2026-05-01T12:00:00Z');
            $broken = new Trace(Source::Activity, "broken $i", $at, 'cycling', [[$point]], endedAt: $at);
            $this->source->traces = [$broken->id => $broken, ...$this->source->traces];
            $this->source->broken[] = $broken->id;
        }
    }

    #[When('every recording can be read again')]
    public function everyRecordingCanBeRead(): void
    {
        $this->source->broken = [];
    }

    #[Then(':count activities are known')]
    public function activitiesAreKnown(int $count): void
    {
        Assert::count($this->known(), $count);
    }

    #[When('photos are imported')]
    public function photosAreImported(): void
    {
        $this->source->photosVersion .= '+';
    }

    #[Then('the source was read :count time(s)')]
    public function theSourceWasRead(int $count): void
    {
        Assert::same($this->source->read, $count);
    }

    #[Then(':count recording(s) was/were asked for')]
    public function recordingsWereAskedFor(int $count): void
    {
        Assert::same($this->source->recordings, $count);
    }

    #[Then(':id was in :places')]
    public function wasIn(string $id, string $places): void
    {
        $expected = array_map(InventedWorld::idOf(...), explode(', ', $places));
        Assert::same($this->placesOf($id), $expected);
    }

    #[Then(':id was in the towns :reached, and passed :passed')]
    public function wasInTheTowns(string $id, string $reached, string $passed): void
    {
        Assert::isInstanceOf($this->visits, InMemoryVisits::class);
        $towns = ['reached' => [], 'passed' => []];
        foreach ($this->visits->townsOf($id) as $visit) {
            $towns[$visit->isReached() ? 'reached' : 'passed'][] = $visit->place->id()?->asString();
        }
        $ids = static fn (string $names): array => array_map(
            InventedWorld::idOf(...),
            array_values(array_filter(explode(', ', $names), static fn (string $name): bool => $name !== '')),
        );
        Assert::same($towns, ['reached' => $ids($reached), 'passed' => $ids($passed)]);
    }

    #[Then(':id went into :first at :firstTime, into :second at :secondTime and into :third at :thirdTime')]
    public function wentInto(
        string $id,
        string $first,
        string $firstTime,
        string $second,
        string $secondTime,
        string $third,
        string $thirdTime,
    ): void {
        Assert::isInstanceOf($this->visits, InMemoryVisits::class);
        Assert::same(array_map(
            static fn (TownVisit $visit): string
                => $visit->place->id()?->asString() . ' ' . $visit->enteredAt->format('H:i'),
            $this->visits->townsOf($id),
        ), [
            InventedWorld::idOf($first) . " $firstTime",
            InventedWorld::idOf($second) . " $secondTime",
            InventedWorld::idOf($third) . " $thirdTime",
        ]);
    }

    #[Then(':id reached the summits :summits')]
    public function reachedTheSummits(string $id, string $summits): void
    {
        Assert::isInstanceOf($this->visits, InMemoryVisits::class);
        $names = array_map(
            static fn (SummitVisit $visit): string => $visit->peak->name,
            $this->visits->summitsOf($id),
        );
        Assert::same(implode(', ', $names), $summits);
    }

    #[Then(':id was nowhere')]
    public function wasNowhere(string $id): void
    {
        Assert::inArray($id, $this->known());
        Assert::same($this->placesOf($id), []);
    }

    #[Then('only :id is known')]
    public function onlyIsKnown(string $id): void
    {
        Assert::same($this->known(), [$id]);
    }

    #[Then('nothing is known')]
    public function nothingIsKnown(): void
    {
        Assert::same($this->known(), []);
    }

    /** @return list<string> */
    private function known(): array
    {
        return array_keys([
            ...$this->visits->fingerprints(Source::Activity),
            ...$this->visits->fingerprints(Source::Photo),
        ]);
    }

    /** @return list<string> the ids of the regions it was in; the country's code while its regions are not known */
    private function placesOf(string $id): array
    {
        Assert::isInstanceOf($this->visits, InMemoryVisits::class);
        $places = array_map(
            static fn (Visit $visit): string => $visit->region?->asString() ?? $visit->country->asString(),
            $this->visits->placesOf($id),
        );
        sort($places);

        return $places;
    }
}
