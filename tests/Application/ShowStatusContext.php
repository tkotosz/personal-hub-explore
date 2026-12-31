<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowStatus\Data\Status;
use App\Application\ShowStatus\Data\StatusQuery;
use App\Application\ShowStatus\ShowStatus;
use App\Domain\Country;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowStatus use case (features/show_status.feature). */
final class ShowStatusContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks at the status')]
    public function theOwnerLooks(): void
    {
        $this->last->value = $this->pipelines->run(ShowStatus::class, new StatusQuery());
    }

    #[Then('it waits for the regions of :country')]
    public function itWaitsFor(string $country): void
    {
        $waiting = array_map(static fn (Country $one): string => $one->name, $this->status()->waitingFor);
        Assert::same($waiting, [$country]);
    }

    #[Then('it waits for the summits of :country')]
    public function itWaitsForSummits(string $country): void
    {
        $waiting = array_map(static fn (Country $one): string => $one->name, $this->status()->waitingForSummits);
        Assert::same([$this->status()->waitingForTowns, $waiting], [[], [$country]]);
    }

    #[Then('it waits for the towns of :country')]
    public function itWaitsForTowns(string $country): void
    {
        $waiting = array_map(static fn (Country $one): string => $one->name, $this->status()->waitingForTowns);
        Assert::same($waiting, [$country]);
    }

    #[Then('it waits for nothing')]
    public function itWaitsForNothing(): void
    {
        Assert::same([
            $this->status()->waitingFor,
            $this->status()->waitingForTowns,
            $this->status()->waitingForSummits,
        ], [[], [], []]);
    }

    #[Then('the photos were read at :time, the activities never')]
    public function thePhotosWereReadAt(string $time): void
    {
        Assert::same($this->status()->photos->readAt?->format('Y-m-d H:i'), $time);
        Assert::null($this->status()->activities->readAt);
    }

    #[Then('nothing went wrong')]
    public function nothingWentWrong(): void
    {
        Assert::null($this->status()->problem);
    }

    #[Then('something went wrong')]
    public function somethingWentWrong(): void
    {
        Assert::notNull($this->status()->problem);
    }

    #[Then('the sports are :sports')]
    public function theSportsAre(string $sports): void
    {
        $shown = [];
        foreach ($this->status()->sports as $sport => $count) {
            $shown[] = "$sport $count";
        }
        Assert::same(implode(', ', $shown), $sports);
    }

    #[Then('the first day is :day')]
    public function theFirstDayIs(string $day): void
    {
        Assert::same($this->status()->firstDay?->asString(), $day);
    }

    private function status(): Status
    {
        Assert::isInstanceOf($this->last->value, Status::class);

        return $this->last->value;
    }
}
