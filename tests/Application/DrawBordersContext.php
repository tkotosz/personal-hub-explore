<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DrawBorders\Data\BordersToDraw;
use App\Application\DrawBorders\Data\DrawnBorders;
use App\Application\DrawBorders\DrawBorders;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the DrawBorders use case (features/draw_borders.feature). */
final class DrawBordersContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the border of :country is drawn')]
    public function aCountryIsDrawn(string $country): void
    {
        $this->draw(new BordersToDraw(InventedWorld::idOf($country), regions: false));
    }

    #[When('the borders of the regions of :country are drawn')]
    public function itsRegionsAreDrawn(string $country): void
    {
        $this->draw(new BordersToDraw(InventedWorld::idOf($country), regions: true));
    }

    #[When('the border of a country that does not exist is drawn')]
    public function noCountryIsDrawn(): void
    {
        $this->draw(new BordersToDraw('XX', regions: false));
    }

    #[Then('the borders are those of :places')]
    public function theBordersAreThoseOf(string $places): void
    {
        $shapes = $this->shapes();
        Assert::same(array_keys($shapes), array_map(InventedWorld::idOf(...), explode(', ', $places)));
        Assert::allCount($shapes, 1);
    }

    #[Then('there are no borders')]
    public function thereAreNoBorders(): void
    {
        Assert::same($this->shapes(), []);
    }

    /** @return array<string, list<string>> */
    private function shapes(): array
    {
        Assert::isInstanceOf($this->last->value, DrawnBorders::class);

        return $this->last->value->shapes;
    }

    private function draw(BordersToDraw $query): void
    {
        $this->last->value = $this->pipelines->run(DrawBorders::class, $query);
    }
}
