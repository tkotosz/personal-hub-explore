<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReadPeaks\Data\PeaksRead;
use App\Application\ReadPeaks\Data\ReadDuePeaks;
use App\Application\ReadPeaks\ReadPeaks;
use App\Domain\Area;
use App\Domain\Peak;
use App\Domain\Peaks;
use App\Infrastructure\InMemory\InMemoryPeakSource;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ReadPeaks use case (features/read_peaks.feature). */
final class ReadPeaksContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Peaks $peaks,
        private readonly InMemoryPeakSource $map,
        private readonly LastResult $last,
    ) {
    }

    #[When('the hub reads the next peaks')]
    public function theHubReadsTheNextPeaks(): void
    {
        $this->map->asked = [];
        $this->last->value = $this->pipelines->run(ReadPeaks::class, new ReadDuePeaks());
        Assert::isInstanceOf($this->last->value, PeaksRead::class);
    }

    #[Given('the map stops answering for peaks')]
    public function theMapStopsAnswering(): void
    {
        $this->map->answers = false;
    }

    #[When('the map answers for peaks again')]
    public function theMapAnswersAgain(): void
    {
        $this->map->answers = true;
    }

    #[Given('the map has the peak :name in :place now')]
    public function theMapHasThePeak(string $name, string $place): void
    {
        $this->map->peaks['XW'][] = InventedWorld::peak(count($this->map->peaks['XW'] ?? []) + 1, $name, $place);
    }

    #[Given('the map has no :gone any more, but :name in :place')]
    public function theMapHasAnotherInstead(string $gone, string $name, string $place): void
    {
        $this->theMapHasThePeak($name, $place);
        $this->keepOnTheMap(static fn (Peak $peak): bool => $peak->name !== $gone);
    }

    #[Given('the map has only the peak :name now')]
    public function theMapHasOnly(string $name): void
    {
        $this->keepOnTheMap(static fn (Peak $peak): bool => $peak->name === $name);
    }

    #[Then('the hub knows the peaks :peaks')]
    public function theHubKnows(string $peaks): void
    {
        $names = array_map(
            static fn (Peak $peak): string => $peak->name,
            $this->peaks->near(new Area(-90.0, 90.0, -180.0, 180.0)),
        );
        Assert::same(implode(', ', $names), $peaks);
    }

    #[Then('the peaks could not be read')]
    public function thePeaksCouldNotBeRead(): void
    {
        Assert::isInstanceOf($this->last->value, PeaksRead::class);
        Assert::notNull($this->last->value->problem);
    }

    #[Then('the map was not asked for peaks')]
    public function theMapWasNotAsked(): void
    {
        Assert::same($this->map->asked, []);
    }

    #[Then('the map was asked for the peaks of :country')]
    public function theMapWasAsked(string $country): void
    {
        Assert::same($this->map->asked, [InventedWorld::idOf($country)]);
    }

    /** @param callable(Peak): bool $stays */
    private function keepOnTheMap(callable $stays): void
    {
        $this->map->peaks['XW'] = array_values(array_filter($this->map->peaks['XW'] ?? [], $stays));
    }
}
