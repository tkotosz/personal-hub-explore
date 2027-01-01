<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeSpot\ChangeSpot;
use App\Application\ChangeSpot\Data\SpotChange;
use App\Application\SaveSpot\Data\Outcome;
use App\Application\SaveSpot\Data\ReferenceToSave;
use App\Application\SaveSpot\Data\SavedSpot;
use App\Application\SaveSpot\Data\SpotToSave;
use App\Application\SaveSpot\SaveSpot;
use App\Application\ShownSpot;
use App\Domain\InvalidValue;
use App\Domain\NoSuchSpot;
use App\Domain\Spot;
use App\Domain\SpotKind;
use App\Domain\SpotReference;
use App\Domain\Spots;
use App\Domain\Uuid;
use App\Infrastructure\InMemory\InMemorySpots;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps the features about the places to visit share: the spots there are, and what one is like. */
final class SpotsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemorySpots $spots,
        private readonly LastResult $last,
    ) {
    }

    #[Given('the spot :name, :mapId in the map, in :place with :url')]
    public function theSpot(string $name, string $mapId, string $place, string $url): void
    {
        $this->save($name, SpotKind::Other, $place, $mapId, new ReferenceToSave($url));
    }

    #[Given('the spot :name, which the map does not know, in :place with :url')]
    public function theUnknownSpot(string $name, string $place, string $url): void
    {
        $this->save($name, SpotKind::Other, $place, null, new ReferenceToSave($url));
    }

    #[Given('the spot :name, a :kind, in :place with the video :title')]
    public function theSpotOfAKind(string $name, string $kind, string $place, string $title): void
    {
        $url = 'https://example.com/' . rawurlencode($title);
        $this->save($name, SpotKind::from($kind), $place, null, new ReferenceToSave($url, $title));
    }

    #[Given('the owner noted :note on :name')]
    public function theOwnerNoted(string $note, string $name): void
    {
        $this->change(new SpotChange($this->idOf($name), note: $note));
    }

    #[Given('the owner was at :name')]
    public function theOwnerWasAt(string $name): void
    {
        $this->change(new SpotChange($this->idOf($name), been: true));
    }

    #[Given('the owner starred :name')]
    public function theOwnerStarred(string $name): void
    {
        $this->change(new SpotChange($this->idOf($name), isStarred: true));
    }

    #[Given('/^"([^"]+)" (gets a star|is removed) while the next change waits$/')]
    public function meanwhile(string $name, string $what): void
    {
        $id = Uuid::fromTrusted($this->idOf($name));
        $this->spots->meanwhile = function (Spots $spots) use ($id, $what): void {
            if ($what === 'is removed') {
                $spots->remove($id);
            } else {
                $this->change(new SpotChange($id->asString(), isStarred: true));
            }
        };
    }

    #[Then('there is/are :count spot(s)')]
    public function thereAreSpots(int $count): void
    {
        Assert::count($this->spots->all(), $count);
    }

    #[Then('there is no such spot')]
    public function thereIsNoSuchSpot(): void
    {
        Assert::isInstanceOf($this->last->value, NoSuchSpot::class);
    }

    #[Then('the value of :field is refused')]
    public function theValueIsRefused(string $field): void
    {
        $refused = $this->last->value;
        Assert::isInstanceOf($refused, InvalidValue::class);
        Assert::same($refused->field, $field);
    }

    #[Then('the spot is in :country')]
    public function theSpotIsIn(string $country): void
    {
        Assert::same($this->shown()->country, $country);
    }

    #[Then('the spot is :mapId in the map')]
    public function theSpotIsInTheMap(string $mapId): void
    {
        Assert::same($this->shown()->spot->mapId?->asString(), $mapId);
    }

    #[Then('the spot has the references :urls')]
    public function theSpotHasTheReferences(string $urls): void
    {
        Assert::same(implode(', ', array_map(
            static fn (SpotReference $reference): string => $reference->address->asString(),
            $this->shown()->spot->references,
        )), $urls);
    }

    #[Then('the note of the spot is :note')]
    public function theNoteIs(string $note): void
    {
        $lines = explode("\n", $this->shown()->spot->note?->asString() ?? '');
        Assert::same(implode(' / ', $lines), $note);
    }

    #[Then('the spot has no note')]
    public function thereIsNoNote(): void
    {
        Assert::null($this->shown()->spot->note);
    }

    #[Then('the spot has a star')]
    public function thereIsAStar(): void
    {
        Assert::true($this->shown()->spot->isStarred);
    }

    #[Then('the spot has no star')]
    public function thereIsNoStar(): void
    {
        Assert::false($this->shown()->spot->isStarred);
    }

    private function save(string $name, SpotKind $kind, string $place, ?string $mapId, ReferenceToSave $video): void
    {
        [$latitude, $longitude] = InventedWorld::place($place);
        $spot = new SpotToSave($name, $kind, $latitude, $longitude, $mapId, references: [$video]);
        $saved = $this->pipelines->run(SaveSpot::class, $spot);
        Assert::isInstanceOf($saved, SavedSpot::class);
        Assert::same($saved->outcome, Outcome::Created);
    }

    private function change(SpotChange $change): void
    {
        Assert::isInstanceOf($this->pipelines->run(ChangeSpot::class, $change), ShownSpot::class);
    }

    private function idOf(string $name): string
    {
        $spot = array_find($this->spots->all(), static fn (Spot $spot): bool => $spot->name->asString() === $name);

        return $spot?->id->asString() ?? throw new LogicException("There is no spot $name");
    }

    /** The spot the last use case gave. */
    private function shown(): ShownSpot
    {
        $last = $this->last->value;
        $shown = $last instanceof SavedSpot ? $last->spot : $last;
        Assert::isInstanceOf($shown, ShownSpot::class);

        return $shown;
    }
}
