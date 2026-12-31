<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowPeaks\Data\PeaksQuery;
use App\Application\ShowPeaks\Data\ShownPeaks;
use App\Application\ShowPeaks\ShowPeaks;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowPeaks use case (features/show_peaks.feature). */
final class ShowPeaksContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at the peaks of :country')]
    public function theOwnerLooks(string $country): void
    {
        $this->last->value = $this->pipelines->run(ShowPeaks::class, new PeaksQuery(InventedWorld::idOf($country)));
    }

    #[Then(':reached is reached and :left is left')]
    public function reachedAndLeft(string $reached, string $left): void
    {
        Assert::isInstanceOf($this->last->value, ShownPeaks::class);
        $names = [true => [], false => []];
        foreach ($this->last->value->peaks as [$peak, $isReached]) {
            $names[$isReached][] = $peak->name;
        }
        Assert::same([implode(', ', $names[true]), implode(', ', $names[false])], [$reached, $left]);
    }
}
