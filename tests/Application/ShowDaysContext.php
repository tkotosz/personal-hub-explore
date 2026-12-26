<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FilterInput;
use App\Application\ShowDays\Data\DaysQuery;
use App\Application\ShowDays\Data\ShownDays;
use App\Application\ShowDays\ShowDays;
use App\Domain\DayThere;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowDays use case (features/show_days.feature). */
final class ShowDaysContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at :count days in :region')]
    public function theOwnerLooks(int $count, string $region): void
    {
        $this->look(InventedWorld::idOf($region), $count, 0);
    }

    #[When('the owner looks at :count days in :region after the first :offset')]
    public function theOwnerLooksFurther(int $count, string $region, int $offset): void
    {
        $this->look(InventedWorld::idOf($region), $count, $offset);
    }

    #[When('the owner looks at :count days in the town :town')]
    #[When('the owner looks at :count days in the town :town after the first :offset')]
    public function theOwnerLooksAtATown(int $count, string $town, int $offset = 0): void
    {
        $this->run(DaysQuery::inTown(InventedWorld::idOf($town), new FilterInput(), $count, $offset));
    }

    #[When('the owner looks at the days in a town that does not exist')]
    public function theOwnerLooksAtNoTown(): void
    {
        $this->run(DaysQuery::inTown('relation/404', new FilterInput(), 10, 0));
    }

    #[When('the owner looks at the days in a region that does not exist')]
    public function theOwnerLooksNowhere(): void
    {
        $this->look('relation/404', 10, 0);
    }

    #[Then('there are :total days, and the ones shown are:')]
    public function theDaysAre(int $total, TableNode $table): void
    {
        $shown = $this->shown();
        Assert::same($shown->total, $total);
        Assert::same(array_map(static fn (DayThere $day): array => [
            'day' => $day->day->asString(),
            'activities' => implode(', ', $day->activities),
            'photos' => implode(', ', $day->photos),
        ], $shown->days), $table->getHash());
    }

    #[Then('there are :total days, and none is shown')]
    public function noneIsShown(int $total): void
    {
        Assert::same($this->shown()->total, $total);
        Assert::same($this->shown()->days, []);
    }

    private function shown(): ShownDays
    {
        Assert::isInstanceOf($this->last->value, ShownDays::class);

        return $this->last->value;
    }

    private function look(string $region, int $first, int $offset): void
    {
        $this->run(DaysQuery::inRegion($region, new FilterInput(), $first, $offset));
    }

    private function run(DaysQuery $query): void
    {
        $this->last->value = $this->pipelines->run(ShowDays::class, $query);
    }
}
