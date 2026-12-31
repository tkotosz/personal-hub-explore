<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowSummitsStatus\Data\SummitsStatus;
use App\Application\ShowSummitsStatus\Data\SummitsStatusQuery;
use App\Application\ShowSummitsStatus\ShowSummitsStatus;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowSummitsStatus use case (features/show_summits_status.feature). */
final class ShowSummitsStatusContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at what is known of the peaks')]
    public function theOwnerLooks(): void
    {
        $this->last->value = $this->pipelines->run(ShowSummitsStatus::class, new SummitsStatusQuery());
    }

    #[Then('the peaks of no country are known')]
    public function noneAreKnown(): void
    {
        Assert::same([$this->status()->countries, $this->status()->elsewhere], [[], []]);
    }

    #[Then(':count peaks of :country are known, read at :time')]
    public function peaksAreKnown(int $count, string $country, string $time): void
    {
        Assert::count($this->status()->countries, 1);
        [$code, $peaks, $readAt] = $this->status()->countries[0];
        Assert::same(
            [$code->asString(), $peaks, $readAt->format('Y-m-d H:i')],
            [InventedWorld::idOf($country), $count, $time],
        );
    }

    #[Then(':activities were elsewhere')]
    public function wereElsewhere(string $activities): void
    {
        Assert::same(implode(', ', $this->status()->elsewhere), $activities);
    }

    private function status(): SummitsStatus
    {
        Assert::isInstanceOf($this->last->value, SummitsStatus::class);

        return $this->last->value;
    }
}
