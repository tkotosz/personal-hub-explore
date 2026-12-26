<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Domain\Source;
use App\Domain\Visit;
use App\Domain\Visits;
use App\Infrastructure\InMemory\InMemoryTraceSource;
use App\Infrastructure\InMemory\InMemoryVisits;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The steps of the ReadTraces use case (features/read_traces.feature). */
final class ReadTracesContext implements Context
{
    public function __construct(private readonly Visits $visits, private readonly InMemoryTraceSource $source)
    {
    }

    #[When('the activity :id is deleted')]
    public function theActivityIsDeleted(string $id): void
    {
        unset($this->source->traces[$id]);
    }

    #[When('the source answers again')]
    public function theSourceAnswersAgain(): void
    {
        $this->source->answers = true;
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
            $towns[$visit->reached ? 'reached' : 'passed'][] = $visit->place->id()?->asString();
        }
        $ids = static fn (string $names): array => array_map(
            InventedWorld::idOf(...),
            array_values(array_filter(explode(', ', $names), static fn (string $name): bool => $name !== '')),
        );
        Assert::same($towns, ['reached' => $ids($reached), 'passed' => $ids($passed)]);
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
            $this->visits->of($id),
        );
        sort($places);

        return $places;
    }
}
