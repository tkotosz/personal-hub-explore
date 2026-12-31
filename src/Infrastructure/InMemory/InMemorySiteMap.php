<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\SiteMap;
use App\Domain\SitePlaces;
use App\Domain\SiteState;
use DateTimeImmutable;

/** The places on the owner's site, in memory: for the tests. */
final class InMemorySiteMap implements SiteMap
{
    private ?SiteState $state = null;
    private ?SitePlaces $places = null;

    public function state(): ?SiteState
    {
        return $this->state;
    }

    public function places(): ?SitePlaces
    {
        return $this->places;
    }

    public function show(): void
    {
        $this->state ??= new SiteState();
    }

    public function hide(): void
    {
        $this->state = $this->places = null;
    }

    public function keep(SitePlaces $places, string $basis, DateTimeImmutable $madeAt): void
    {
        if ($this->state === null) {
            return;
        }
        $this->places = $places;
        $this->state = new SiteState(
            $madeAt,
            $basis,
            count($places->countries),
            count($places->towns),
            count($places->summits),
        );
    }
}
