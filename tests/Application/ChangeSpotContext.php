<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeSpot\ChangeSpot;
use App\Application\ChangeSpot\Data\SpotChange;
use App\Application\MergeSpots\Data\SpotsToMerge;
use App\Application\MergeSpots\MergeSpots;
use App\Application\RemoveSpot\Data\SpotToRemove;
use App\Application\RemoveSpot\RemoveSpot;
use App\Domain\Spot;
use App\Domain\SpotReference;
use App\Domain\Spots;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ChangeSpot, MergeSpots and RemoveSpot use cases (features/change_spot.feature). */
final class ChangeSpotContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Spots $spots,
        private readonly LastResult $last,
    ) {
    }

    #[When('the owner says that they were at :name')]
    public function theOwnerSaysTheyWereAt(string $name): void
    {
        $this->change(new SpotChange($this->spot($name)->id->asString(), been: true));
    }

    #[When('the owner says that they were not at :name')]
    public function theOwnerSaysTheyWereNotAt(string $name): void
    {
        $this->change(new SpotChange($this->spot($name)->id->asString(), been: false));
    }

    #[When('the owner stars :name')]
    public function theOwnerStars(string $name): void
    {
        $this->change(new SpotChange($this->spot($name)->id->asString(), isStarred: true));
    }

    #[When('the owner takes the star away from :name')]
    public function theOwnerTakesTheStarAway(string $name): void
    {
        $this->change(new SpotChange($this->spot($name)->id->asString(), isStarred: false));
    }

    #[When('the owner calls :name :other')]
    public function theOwnerCalls(string $name, string $other): void
    {
        $this->change(new SpotChange($this->spot($name)->id->asString(), name: $other));
    }

    #[When('the owner notes :note on :name')]
    public function theOwnerNotes(string $note, string $name): void
    {
        $this->change(new SpotChange($this->spot($name)->id->asString(), note: $note));
    }

    #[When('the owner moves :name to :place')]
    public function theOwnerMoves(string $name, string $place): void
    {
        [$latitude, $longitude] = InventedWorld::place($place);
        $id = $this->spot($name)->id->asString();
        $this->change(new SpotChange($id, latitude: $latitude, longitude: $longitude));
    }

    #[When('the owner moves :name to a latitude alone')]
    public function theOwnerMovesHalf(string $name): void
    {
        $this->change(new SpotChange($this->spot($name)->id->asString(), latitude: 11.0));
    }

    #[When('the owner takes the video :url away from :name')]
    public function theOwnerTakesAway(string $url, string $name): void
    {
        $spot = $this->spot($name);
        $reference = array_find(
            $spot->references,
            static fn (SpotReference $reference): bool => $reference->address->asString() === $url,
        );
        Assert::notNull($reference);
        $this->change(new SpotChange($spot->id->asString(), removeReferences: [$reference->id->asString()]));
    }

    #[When('the owner merges :merge into :keep')]
    public function theOwnerMerges(string $merge, string $keep): void
    {
        $this->last->value = $this->pipelines->run(MergeSpots::class, new SpotsToMerge(
            $this->spot($keep)->id->asString(),
            $this->spot($merge)->id->asString(),
        ));
    }

    #[When('the owner removes :name')]
    public function theOwnerRemoves(string $name): void
    {
        $spot = new SpotToRemove($this->spot($name)->id->asString());
        $this->last->value = $this->pipelines->run(RemoveSpot::class, $spot);
    }

    #[When('the owner removes a spot that does not exist')]
    public function theOwnerRemovesNothing(): void
    {
        $nothing = new SpotToRemove('00000000-0000-4000-8000-000000000000');
        $this->last->value = $this->pipelines->run(RemoveSpot::class, $nothing);
    }

    private function change(SpotChange $change): void
    {
        $this->last->value = $this->pipelines->run(ChangeSpot::class, $change);
    }

    private function spot(string $name): Spot
    {
        return array_find($this->spots->all(), static fn (Spot $spot): bool => $spot->name->asString() === $name)
            ?? throw new LogicException("There is no spot $name");
    }

    #[Then('the spots the owner was at are :names')]
    public function theSpotsBeenAre(string $names): void
    {
        $this->assertSpots($names, been: true);
    }

    #[Then('the spots to visit are :names')]
    public function theSpotsToVisitAre(string $names): void
    {
        $this->assertSpots($names, been: false);
    }

    private function assertSpots(string $names, bool $been): void
    {
        $spots = array_filter($this->spots->all(), static fn (Spot $spot): bool => $spot->been === $been);
        Assert::same(
            implode(', ', array_map(static fn (Spot $spot): string => $spot->name->asString(), $spots)),
            $names,
        );
    }
}
