<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SaveSpot\Data\Outcome;
use App\Application\SaveSpot\Data\ReferenceToSave;
use App\Application\SaveSpot\Data\SavedSpot;
use App\Application\SaveSpot\Data\SpotToSave;
use App\Application\SaveSpot\SaveSpot;
use App\Domain\Spot;
use App\Domain\SpotKind;
use App\Domain\Spots;
use App\Tests\Support\InventedWorld;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SaveSpot use case (features/save_spot.feature). */
final class SaveSpotContext implements Context
{
    /** Meters in one degree of latitude. */
    private const float METERS_PER_DEGREE = 111_195.0;

    /** What the owner wanted to save last. */
    private ?SpotToSave $wanted = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Spots $spots,
        private readonly LastResult $last,
    ) {
    }

    #[When('/^the owner saves "([^"]+)" in "([^"]+)" with "([^"]+)"$/')]
    public function theOwnerSaves(string $name, string $place, string $url): void
    {
        $this->save(self::place($name, null, $place, [new ReferenceToSave($url)]));
    }

    #[When('/^the owner saves "([^"]+)", "([^"]+)" in the map, in "([^"]+)" with "([^"]+)"$/')]
    public function theOwnerSavesWhatTheMapKnows(string $name, string $mapId, string $place, string $url): void
    {
        $this->save(self::place($name, $mapId, $place, [new ReferenceToSave($url)]));
    }

    #[When('/^the owner saves "([^"]+)", "([^"]+)" in the map, (\d+) meters from "([^"]+)" with "([^"]+)"$/')]
    public function theOwnerSavesNear(string $name, string $mapId, int $meters, string $place, string $url): void
    {
        $this->save(self::place($name, $mapId, $place, [new ReferenceToSave($url)], meters: $meters));
    }

    #[When('/^the owner saves "([^"]+)", unknown in the map, (\d+) meters from "([^"]+)" with "([^"]+)"$/')]
    public function theOwnerSavesTheUnknownNear(string $name, int $meters, string $place, string $url): void
    {
        $this->save(self::place($name, null, $place, [new ReferenceToSave($url)], meters: $meters));
    }

    #[When('/^the owner saves "([^"]+)", "([^"]+)" in the map, in "([^"]+)" with the note "([^"]+)"$/')]
    public function theOwnerSavesWithANote(string $name, string $mapId, string $place, string $note): void
    {
        $this->save(self::place($name, $mapId, $place, [], $note));
    }

    #[When('/^the owner saves "([^"]+)", "([^"]+)" in the map, in "([^"]+)" with a star$/')]
    public function theOwnerSavesWithAStar(string $name, string $mapId, string $place): void
    {
        $this->save(self::place($name, $mapId, $place, [], isStarred: true));
    }

    #[When('/^the owner saves a place with (.+)$/')]
    public function theOwnerSavesWhatIsNone(string $what): void
    {
        $given = explode('"', $what)[1] ?? '';
        $other = SpotKind::Other;
        $this->save(match (true) {
            $what === 'no name' => new SpotToSave(' ', $other, 11.5, 21.0),
            $what === 'a latitude of 91' => new SpotToSave('Falls', $other, 91.0, 21.0),
            $what === 'a longitude of 181' => new SpotToSave('Falls', $other, 11.5, 181.0),
            str_starts_with($what, 'the map id') => new SpotToSave('Falls', $other, 11.5, 21.0, $given),
            str_starts_with($what, 'the country') => new SpotToSave('Falls', $other, 11.5, 21.0, country: $given),
            default => new SpotToSave('Falls', $other, 11.5, 21.0, references: [new ReferenceToSave($given)]),
        });
    }

    #[When('the owner says that a new place is one that does not exist')]
    public function theOwnerAddsToNothing(): void
    {
        $nothing = '00000000-0000-4000-8000-000000000000';
        $this->save(new SpotToSave('Falls', SpotKind::Other, 11.5, 21.0, addTo: $nothing));
    }

    #[When('the owner says that it is :name')]
    public function theOwnerSaysWhichItIs(string $name): void
    {
        $spot = array_find($this->spots->all(), static fn (Spot $spot): bool => $spot->name->asString() === $name);
        $this->save($this->wantedAgain($spot?->id->asString(), false));
    }

    #[When('the owner says that it is another one')]
    public function theOwnerSaysItIsAnother(): void
    {
        $this->save($this->wantedAgain(null, true));
    }

    #[Then('it is saved as a new spot')]
    public function itIsNew(): void
    {
        Assert::same($this->saved()->outcome, Outcome::Created);
    }

    #[Then('it is added to the spot :name')]
    public function itIsAddedTo(string $name): void
    {
        Assert::same($this->saved()->outcome, Outcome::Added);
        Assert::same($this->saved()->spot?->spot->name->asString(), $name);
    }

    #[Then('nothing is new about the spot :name')]
    public function nothingIsNew(string $name): void
    {
        Assert::same($this->saved()->outcome, Outcome::Unchanged);
        Assert::same($this->saved()->spot?->spot->name->asString(), $name);
    }

    #[Then('it may be the spot :name')]
    public function itMayBe(string $name): void
    {
        Assert::same($this->saved()->outcome, Outcome::Similar);
        Assert::null($this->saved()->spot);
        Assert::count($this->saved()->similar, 1);
        Assert::same($this->saved()->similar[0]->spot->name->asString(), $name);
    }

    /** @param list<ReferenceToSave> $references */
    private static function place(
        string $name,
        ?string $mapId,
        string $place,
        array $references,
        ?string $note = null,
        int $meters = 0,
        bool $isStarred = false,
    ): SpotToSave {
        [$latitude, $longitude] = InventedWorld::place($place);
        $latitude += $meters / self::METERS_PER_DEGREE;

        return new SpotToSave(
            $name,
            SpotKind::Other,
            $latitude,
            $longitude,
            $mapId,
            note: $note,
            references: $references,
            isStarred: $isStarred,
        );
    }

    private function save(SpotToSave $spot): void
    {
        $this->wanted = $spot;
        $this->last->value = $this->pipelines->run(SaveSpot::class, $spot);
    }

    private function wantedAgain(?string $addTo, bool $isAnother): SpotToSave
    {
        $wanted = $this->wanted ?? throw new LogicException('Nothing was to be saved yet');

        return new SpotToSave(
            $wanted->name,
            $wanted->kind,
            $wanted->latitude,
            $wanted->longitude,
            $wanted->mapId,
            $wanted->country,
            $wanted->note,
            $wanted->references,
            $addTo,
            $isAnother,
            $wanted->isStarred,
        );
    }

    private function saved(): SavedSpot
    {
        $saved = $this->last->value;
        Assert::isInstanceOf($saved, SavedSpot::class);

        return $saved;
    }
}
