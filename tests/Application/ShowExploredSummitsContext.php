<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowExploredSummits\Data\ExploredSummitsQuery;
use App\Application\ShowExploredSummits\Data\ShownExploredSummits;
use App\Application\ShowExploredSummits\ShowExploredSummits;
use App\Domain\DayThere;
use App\Domain\ExploredSummit;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowExploredSummits use case (features/show_explored_summits.feature). */
final class ShowExploredSummitsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at the summits they were on')]
    public function theOwnerLooks(): void
    {
        $this->last->value = $this->pipelines->run(ShowExploredSummits::class, new ExploredSummitsQuery());
    }

    #[When('the owner looks at the summit :summit they were on')]
    public function theOwnerLooksAtOne(string $summit): void
    {
        $query = new ExploredSummitsQuery(InventedWorld::idOf($summit));
        $this->last->value = $this->pipelines->run(ShowExploredSummits::class, $query);
    }

    #[Then('they were on :summits')]
    public function theyWereOn(string $summits): void
    {
        $reached = array_filter($this->shown(), static fn (ExploredSummit $summit): bool => $summit->isReached());
        $names = array_map(static fn (ExploredSummit $summit): string => $summit->peak->name, $reached);
        Assert::same(implode(', ', $names), $summits);
    }

    #[Then('they were on :summit on :days')]
    public function theyWereOnItOn(string $summit, string $days): void
    {
        Assert::same(implode(', ', array_map(
            static fn (DayThere $day): string => $day->day->asString()
                . ' (' . implode(', ', [...$day->activities, ...$day->photos]) . ')',
            $this->named($summit)->days,
        )), $days);
    }

    #[Then('the photos of :summit do not count')]
    public function thePhotosDoNotCount(string $summit): void
    {
        Assert::true($this->named($summit)->ignoresPhotos);
        Assert::false($this->named($summit)->isReached());
    }

    private function named(string $name): ExploredSummit
    {
        $summit = array_find($this->shown(), static fn (ExploredSummit $one): bool => $one->peak->name === $name);
        Assert::notNull($summit);

        return $summit;
    }

    /** @return list<ExploredSummit> */
    private function shown(): array
    {
        Assert::isInstanceOf($this->last->value, ShownExploredSummits::class);

        return $this->last->value->summits;
    }
}
