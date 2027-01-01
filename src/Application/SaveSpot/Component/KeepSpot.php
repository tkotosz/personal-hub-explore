<?php

declare(strict_types=1);

namespace App\Application\SaveSpot\Component;

use App\Application\NameCountry;
use App\Application\SaveSpot\Data\CheckedSpot;
use App\Application\SaveSpot\Data\Outcome;
use App\Application\SaveSpot\Data\SavedSpot;
use App\Domain\NoSuchSpot;
use App\Domain\SameSpot;
use App\Domain\Spot;
use App\Domain\SpotReference;
use App\Domain\Spots;
use App\Domain\WebAddress;
use Psr\Clock\ClockInterface;

/** Added to the spot it is already, or kept as a new one. When it is not certain which, nothing is kept. */
final readonly class KeepSpot
{
    public function __construct(private Spots $spots, private NameCountry $show, private ClockInterface $clock)
    {
    }

    public function __invoke(CheckedSpot $new): SavedSpot|NoSuchSpot
    {
        return $this->spots->oneAtATime(fn (): SavedSpot|NoSuchSpot => $this->kept($new));
    }

    private function kept(CheckedSpot $new): SavedSpot|NoSuchSpot
    {
        $all = $this->spots->all();
        $knownInMap = SameSpot::byMapId($all, $new->mapId);
        $known = $knownInMap;
        if ($new->addTo !== null) {
            // as it is now
            $known = $this->spots->of($new->addTo);
            if ($known === null) {
                return new NoSuchSpot('addTo');
            }
        }
        if (!$new->isAnother) {
            $known ??= SameSpot::byName($all, $new->name, $new->position);
        }
        if ($known !== null) {
            // an id of the map belongs to one spot only
            return $this->addTo($known, $new, $knownInMap === null);
        }
        $similar = $new->isAnother ? [] : SameSpot::similar($all, $new->name, $new->position, $new->mapId);
        if ($similar !== []) {
            return new SavedSpot(Outcome::Similar, null, array_map($this->show->of(...), $similar));
        }
        $spot = new Spot(
            $this->spots->nextId(),
            $new->name,
            $new->kind,
            $new->position,
            $new->mapId,
            $new->country,
            $new->note,
            false,
            $new->isStarred,
            $this->references($new),
            $this->clock->now(),
        );
        $this->spots->put($spot);

        return new SavedSpot(Outcome::Created, $this->show->of($spot));
    }

    private function addTo(Spot $known, CheckedSpot $new, bool $withMapId): SavedSpot
    {
        $filled = $known->filledWith(
            $withMapId ? $new->mapId : null,
            $new->country,
            $new->note,
            $new->isStarred,
            $this->references($new),
        );
        $isChanged = $filled->mapId !== $known->mapId || $filled->country !== $known->country
            || $filled->note !== $known->note || $filled->isStarred !== $known->isStarred
            || count($filled->references) > count($known->references);
        if ($isChanged) {
            $this->spots->put($filled);
        }

        return new SavedSpot($isChanged ? Outcome::Added : Outcome::Unchanged, $this->show->of($filled));
    }

    /** @return list<SpotReference> */
    private function references(CheckedSpot $new): array
    {
        $now = $this->clock->now();

        return array_map(
            /** @param array{WebAddress, ?string} $reference */
            fn (array $reference): SpotReference
                => new SpotReference($this->spots->nextId(), $reference[0], $reference[1], $now),
            $new->references,
        );
    }
}
