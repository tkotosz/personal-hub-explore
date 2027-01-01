<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShownSpot;
use App\Application\ShowSpots\Data\ShownSpots;
use App\Application\ShowSpots\Data\SpotsQuery;
use App\Application\ShowSpots\ShowSpots;
use App\Domain\SpotKind;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowSpots use case (features/show_spots.feature). */
final class ShowSpotsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner looks for spots in the country :code')]
    public function theOwnerLooksInACountry(string $code): void
    {
        $this->look(new SpotsQuery(country: $code));
    }

    #[When('the owner looks for spots of kind :kind')]
    public function theOwnerLooksForAKind(string $kind): void
    {
        $this->look(new SpotsQuery(kind: SpotKind::from($kind)));
    }

    #[When('the owner looks for spots with :text')]
    public function theOwnerLooksForWords(string $text): void
    {
        $this->look(new SpotsQuery(text: $text));
    }

    #[When('the owner looks for spots with a star')]
    public function theOwnerLooksForStars(): void
    {
        $this->look(new SpotsQuery(isStarred: true));
    }

    #[When('the owner looks for spots without a star')]
    public function theOwnerLooksForNoStars(): void
    {
        $this->look(new SpotsQuery(isStarred: false));
    }

    #[Then('the spots found are :names')]
    public function theSpotsFoundAre(string $names): void
    {
        $shown = $this->last->value;
        Assert::isInstanceOf($shown, ShownSpots::class);
        Assert::same(implode(', ', array_map(
            static fn (ShownSpot $shown): string => $shown->spot->name->asString(),
            $shown->spots,
        )), $names);
    }

    private function look(SpotsQuery $query): void
    {
        $this->last->value = $this->pipelines->run(ShowSpots::class, $query);
    }
}
