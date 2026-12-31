<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowSummits\Data\ShownSummits;
use App\Application\ShowSummits\Data\SummitsQuery;
use App\Application\ShowSummits\ShowSummits;
use App\Domain\Summit;
use App\Domain\SummitReached;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowSummits use case (features/show_summits.feature). */
final class ShowSummitsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at the summits')]
    public function theOwnerLooks(): void
    {
        $this->last->value = $this->pipelines->run(ShowSummits::class, new SummitsQuery());
    }

    #[Then('the summits are :summits')]
    public function theSummitsAre(string $summits): void
    {
        $names = array_map(static fn (Summit $summit): string => $summit->peak->name, $this->shown());
        Assert::same(implode(', ', $names), $summits);
    }

    #[Then(':name was reached by :activities')]
    public function wasReachedBy(string $name, string $activities): void
    {
        $summit = array_find($this->shown(), static fn (Summit $summit): bool => $summit->peak->name === $name);
        Assert::notNull($summit);
        Assert::same(implode(', ', array_map(
            static fn (SummitReached $visit): string => $visit->activity . ($visit->isFirst ? ' (new)' : ''),
            $summit->visits,
        )), $activities);
    }

    /** @return list<Summit> */
    private function shown(): array
    {
        Assert::isInstanceOf($this->last->value, ShownSummits::class);

        return $this->last->value->summits;
    }
}
