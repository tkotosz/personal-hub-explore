<?php

declare(strict_types=1);

namespace App\Application\ChangeSpot\Component;

use App\Application\ChangeSpot\Data\SpotChange;
use App\Application\FindSpot;
use App\Application\NameCountry;
use App\Application\ShownSpot;
use App\Domain\CountryAt;
use App\Domain\InvalidValue;
use App\Domain\NoSuchSpot;
use App\Domain\Position;
use App\Domain\Spot;
use App\Domain\SpotName;
use App\Domain\SpotNote;
use App\Domain\Spots;
use App\Domain\Uuid;

/** All of the change, or nothing of it. A spot that moved to another country gets that one. */
final readonly class ApplyChange
{
    public function __construct(
        private FindSpot $find,
        private Spots $spots,
        private CountryAt $countryAt,
        private NameCountry $show,
    ) {
    }

    public function __invoke(SpotChange $change): ShownSpot|InvalidValue|NoSuchSpot
    {
        return $this->spots->oneAtATime(fn (): ShownSpot|InvalidValue|NoSuchSpot => $this->changed($change));
    }

    private function changed(SpotChange $change): ShownSpot|InvalidValue|NoSuchSpot
    {
        $spot = $this->find->by($change->id);
        if ($spot instanceof NoSuchSpot) {
            return $spot;
        }
        $name = $change->name === null ? $spot->name : SpotName::from($change->name);
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $position = self::position($change, $spot);
        if ($position instanceof InvalidValue) {
            return $position;
        }
        $note = $change->note === null ? $spot->note : SpotNote::from($change->note);
        if ($note instanceof InvalidValue) {
            return $note;
        }
        $references = [];
        foreach ($change->removeReferences as $index => $id) {
            $reference = Uuid::from($id, "removeReferences.$index");
            if ($reference instanceof InvalidValue) {
                return $reference;
            }
            $references[] = $reference;
        }

        $changed = new Spot(
            $spot->id,
            $name,
            $change->kind ?? $spot->kind,
            $position,
            $spot->mapId,
            $position->equals($spot->position) ? $spot->country : $this->countryAt->after($spot->country, $position),
            $note,
            $change->been ?? $spot->been,
            $change->isStarred ?? $spot->isStarred,
            $spot->references,
            $spot->savedAt,
            $spot->route,
        )->withoutReferences($references);
        $this->spots->put($changed);

        return $this->show->of($changed);
    }

    private static function position(SpotChange $change, Spot $spot): Position|InvalidValue
    {
        if ($change->latitude === null && $change->longitude === null) {
            return $spot->position;
        }
        if ($change->latitude === null || $change->longitude === null) {
            $missing = $change->latitude === null ? 'latitude' : 'longitude';

            return new InvalidValue($missing, 'REQUIRED', 'A position has a latitude and a longitude.');
        }

        return $spot->route === null
            ? Position::from($change->latitude, $change->longitude)
            : new InvalidValue('latitude', 'HAS_ROUTE', 'It is at the start of its route, and moves only with that.');
    }
}
