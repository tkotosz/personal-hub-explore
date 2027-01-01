<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Filter;
use App\Domain\IgnoredPhotos;
use App\Domain\Mark;
use App\Domain\Marks;
use App\Domain\Peak;
use App\Domain\SiteMap;
use App\Domain\SitePlaces;
use App\Domain\Source;
use App\Domain\SourceReadings;
use App\Domain\Visits;
use Psr\Clock\ClockInterface;

/**
 * Makes the places on the owner's site, while they are shown there: at once when the owner said something (`renew()`),
 * and by the worker when it is due (`renewDue()`), which also puts right what a request could not finish. Nothing is
 * made before it is known which activities are kept off the site. They are made by one at a time, and what the owner
 * said is read only then: so the last ones kept are always those with everything said before.
 */
final readonly class SiteLayer
{
    /** What is younger is not on the site: nobody can see there where the owner is. */
    private const int HOURS_HELD_BACK = 24;

    public function __construct(
        private SiteMap $site,
        private PlacesForSite $places,
        private Visits $visits,
        private Marks $marks,
        private IgnoredPhotos $ignored,
        private SourceReadings $readings,
        private ClockInterface $clock,
    ) {
    }

    public function renew(): void
    {
        if ($this->site->state() !== null) {
            $this->site->oneAtATime(fn (): ?SitePlaces => $this->make($this->basis()));
        }
    }

    /** @return ?SitePlaces null: nothing was due */
    public function renewDue(): ?SitePlaces
    {
        if ($this->site->state() === null) {
            return null;
        }

        return $this->site->oneAtATime(function (): ?SitePlaces {
            $basis = $this->basis();

            return $this->site->state()?->isDueAt($this->clock->now(), $basis) === true ? $this->make($basis) : null;
        });
    }

    /**
     * @param string $basis from before the places are read: when the owner says something meanwhile, they are due again
     * @return ?SitePlaces null: not possible yet
     */
    private function make(string $basis): ?SitePlaces
    {
        if (!$this->readings->of(Source::Activity)->knowsOffSite()) {
            return null;
        }
        $now = $this->clock->now();
        $places = $this->places->by(Filter::forSite($now->modify('-' . self::HOURS_HELD_BACK . ' hours')));
        $this->site->keep($places, $basis, $now);

        return $places;
    }

    /** Another one whenever the owner said something the places depend on, or something in them is gone or changed. */
    private function basis(): string
    {
        $said = [
            ...array_map(static fn (Mark $mark): string => $mark->place->country->asString()
                . " {$mark->place->id()?->asString()} " . ($mark->been ? 'been' : 'not been'), $this->marks->all()),
            ...array_map(static fn (Peak $summit): string => $summit->id->asString(), $this->ignored->summits()),
        ];
        sort($said);

        return hash('xxh128', implode('|', [...$said, $this->visits->siteVersion()]));
    }
}
