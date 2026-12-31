<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\IgnoreSummitPhotos\Data\PhotosOnSummit;
use App\Application\IgnoreSummitPhotos\IgnoreSummitPhotos;
use App\Domain\ExploredSummit;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the IgnoreSummitPhotos use case (features/ignore_summit_photos.feature). */
final class IgnoreSummitPhotosContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[Given('the owner said that they were not on :summit')]
    public function theOwnerSaid(string $summit): void
    {
        $this->theOwnerSays($summit);
        Assert::isInstanceOf($this->last->value, ExploredSummit::class);
    }

    #[When('the owner says that they were not on :summit')]
    public function theOwnerSays(string $summit): void
    {
        $command = new PhotosOnSummit(InventedWorld::idOf($summit), ignore: true);
        $this->last->value = $this->pipelines->run(IgnoreSummitPhotos::class, $command);
    }

    #[When('the owner takes back that they were not on :summit')]
    public function theOwnerTakesItBack(string $summit): void
    {
        $command = new PhotosOnSummit(InventedWorld::idOf($summit), ignore: false);
        $this->last->value = $this->pipelines->run(IgnoreSummitPhotos::class, $command);
        Assert::isInstanceOf($this->last->value, ExploredSummit::class);
    }
}
