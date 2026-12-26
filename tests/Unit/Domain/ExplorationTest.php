<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\CountryCode;
use App\Domain\Exploration;
use App\Domain\Filter;
use App\Domain\Mark;
use App\Domain\Place;
use App\Domain\PlaceId;
use App\Domain\Region;
use App\Domain\Town;
use PHPUnit\Framework\TestCase;

/** A city that is a region and a town in one border, with one id: what is said about the one is said about both. */
final class ExplorationTest extends TestCase
{
    public function testACitySaidByHand(): void
    {
        $explored = $this->after(Mark::been($this->city(), null));

        self::assertTrue($explored->region($this->region())->visited);
        self::assertTrue($explored->town($this->town())->visited);
        self::assertSame(['relation/9' => 1], $explored->visitedTowns($this->city()->country));
        self::assertEquals([$this->town()->id], $explored->towns());
    }

    public function testNotInACity(): void
    {
        $explored = $this->after(Mark::notBeen($this->city()));

        self::assertFalse($explored->region($this->region())->visited);
        self::assertFalse($explored->town($this->town())->mark?->been);
        self::assertSame([], $explored->visitedTowns($this->city()->country));
    }

    private function after(Mark $mark): Exploration
    {
        return new Exploration([], [], [$mark], ['relation/9' => true], Filter::everything());
    }

    private function city(): Place
    {
        return new Place(CountryCode::fromTrusted('XW'), PlaceId::fromTrusted('relation/9'));
    }

    private function region(): Region
    {
        return new Region(PlaceId::fromTrusted('relation/9'), CountryCode::fromTrusted('XW'), 'City');
    }

    private function town(): Town
    {
        return new Town(PlaceId::fromTrusted('relation/9'), $this->region(), 'City');
    }
}
