<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\NoteOffSite\Data\OffSiteChange;
use App\Application\NoteOffSite\Data\OffSiteNoted;
use App\Application\NoteOffSite\NoteOffSite;
use App\Application\RenewSitePlaces\Data\RenewDueSitePlaces;
use App\Application\RenewSitePlaces\Data\SitePlacesRenewed;
use App\Application\RenewSitePlaces\RenewSitePlaces;
use App\Application\ShowOnSite\Data\PlacesOnSite;
use App\Application\ShowOnSite\ShowOnSite;
use App\Application\ShowPublicPlaces\Data\PublicPlacesQuery;
use App\Application\ShowPublicPlaces\Data\ShownPublicPlaces;
use App\Application\ShowPublicPlaces\ShowPublicPlaces;
use App\Application\ShowSitePlaces\Data\ShownSitePlaces;
use App\Application\ShowSitePlaces\Data\SitePlacesQuery;
use App\Application\ShowSitePlaces\ShowSitePlaces;
use App\Domain\SiteArea;
use App\Domain\SitePlaces;
use App\Domain\SiteState;
use App\Domain\SiteSummit;
use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\SourceReadings;
use App\Domain\Trace;
use App\Infrastructure\InMemory\InMemoryTraceSource;
use App\Tests\Support\InventedWorld;
use App\Tests\Support\TestClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use DateTimeImmutable;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the use cases about the owner's site: ShowOnSite, ShowSitePlaces, ShowPublicPlaces, RenewSitePlaces and
 * NoteOffSite (features/show_on_site.feature).
 */
final class ShowOnSiteContext implements Context
{
    private int $recordings = 0;

    /** @var array<string, string> the countries a visitor saw while an activity or a photo was read, by its id */
    private array $seenMeanwhile = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryTraceSource $source,
        private readonly SourceReadings $readings,
        private readonly TestClock $clock,
    ) {
    }

    #[Given('a photo :id in :place at :time')]
    public function aPhotoAt(string $id, string $place, string $time): void
    {
        $at = new SafeDateTimeImmutable("{$time}Z");
        $lines = [[[...InventedWorld::place($place), $at->getTimestamp()]]];
        $this->source->traces[$id] = new Trace(Source::Photo, $id, $at, null, $lines);
    }

    #[Given('the activity :id is kept off the site')]
    public function isKeptOff(string $id): void
    {
        $this->keepOff($id, true);
    }

    /** Every reading takes 5 minutes, so the activity is kept off before the one after it. */
    #[When('the activity :id is kept off the site while :other is read, and each reading takes 5 minutes')]
    public function isKeptOffMeanwhile(string $id, string $other): void
    {
        $this->source->meanwhile = function (string $read) use ($id, $other): void {
            $this->seenMeanwhile[$read] = self::names($this->places()->countries);
            if ($read === $other) {
                $this->keepOff($id, true);
            }
            $this->clock->pass(5 * 60);
        };
    }

    #[Then('while :id was read a visitor saw the countries :countries')]
    public function aVisitorSawTheCountries(string $id, string $countries): void
    {
        Assert::same($this->seenMeanwhile[$id] ?? null, $countries);
    }

    #[When('the activity :id is put back on the site')]
    public function isPutBack(string $id): void
    {
        $this->keepOff($id, false);
    }

    #[When('the hub hears that the activity :id is kept off the site')]
    public function theHubHearsItIsKeptOff(string $id): void
    {
        $this->hear(new OffSiteChange($id, true));
    }

    #[When('the hub hears that the activity :id is put back on the site')]
    public function theHubHearsItIsPutBack(string $id): void
    {
        $this->hear(new OffSiteChange($id, false));
    }

    #[When('the activity :id turns out to be a :sport')]
    public function turnsOutToBe(string $id, string $sport): void
    {
        $known = $this->source->traces[$id];
        $this->change($id, $known->endedAt, $known->isOffSite, $sport);
    }

    #[When('it is not known yet when the activity :id ended')]
    public function itsEndIsNotKnown(string $id): void
    {
        $this->change($id, null, $this->source->traces[$id]->isOffSite);
    }

    #[When('it is known that the activity :id ended at :time')]
    public function itsEndIsKnown(string $id, string $time): void
    {
        $this->change($id, new SafeDateTimeImmutable("{$time}Z"), $this->source->traces[$id]->isOffSite);
    }

    #[Given('the activities were last read before any could be kept off')]
    public function theActivitiesWereReadBefore(): void
    {
        $reading = $this->readings->of(Source::Activity);
        $this->readings->keep(new SourceReading(
            Source::Activity,
            $reading->readAt,
            $reading->askedAt,
            $reading->borders,
        ));
    }

    #[When('the owner shows the places on their site')]
    public function theOwnerShowsThem(): void
    {
        $this->show(true);
    }

    #[When('the owner takes the places off their site')]
    public function theOwnerTakesThemOff(): void
    {
        $this->show(false);
    }

    #[When('the site is renewed when it is time')]
    public function theSiteIsRenewed(): void
    {
        $this->renew();
    }

    #[Then('the site is up to date')]
    public function theSiteIsUpToDate(): void
    {
        Assert::null($this->renew()->places);
    }

    #[Then('no recording was asked for again')]
    public function noRecordingWasAskedFor(): void
    {
        Assert::same($this->source->recordings, $this->recordings);
    }

    #[Then('a visitor sees no map')]
    public function aVisitorSeesNoMap(): void
    {
        Assert::null($this->visited());
    }

    #[Then('a visitor sees the countries :countries')]
    public function aVisitorSeesTheCountries(string $countries): void
    {
        Assert::same(self::names($this->places()->countries), $countries);
    }

    #[Then('a visitor sees the regions :regions')]
    public function aVisitorSeesTheRegions(string $regions): void
    {
        Assert::same(self::names($this->places()->regions), $regions);
    }

    #[Then('a visitor sees the towns :towns')]
    public function aVisitorSeesTheTowns(string $towns): void
    {
        Assert::same(self::names($this->places()->towns), $towns);
    }

    #[Then('a visitor sees the summits :summits')]
    public function aVisitorSeesTheSummits(string $summits): void
    {
        Assert::same(self::names($this->places()->summits), $summits);
    }

    #[Then('for a visitor :one has the strength :strength and :other :otherStrength')]
    public function hasTheStrength(string $one, int $strength, string $other, int $otherStrength): void
    {
        $strengths = array_column($this->places()->countries, 'strength', 'name');
        Assert::same([$strengths[$one], $strengths[$other]], [$strength, $otherStrength]);
    }

    #[Then('the site shows nothing')]
    public function theSiteShowsNothing(): void
    {
        Assert::null($this->state());
    }

    #[Then('the site shows :countries countries, :towns towns and :summits summits, made at :time')]
    public function theSiteShows(int $countries, int $towns, int $summits, string $time): void
    {
        $state = $this->state();
        Assert::same(
            [$state?->countries, $state?->towns, $state?->summits, $state?->madeAt?->format('Y-m-d H:i')],
            [$countries, $towns, $summits, $time],
        );
    }

    private function keepOff(string $id, bool $isOff): void
    {
        $this->change($id, $this->source->traces[$id]->endedAt, $isOff);
    }

    private function hear(OffSiteChange $change): void
    {
        Assert::isInstanceOf($this->pipelines->run(NoteOffSite::class, $change), OffSiteNoted::class);
    }

    private function change(string $id, ?DateTimeImmutable $endedAt, bool $isOff, ?string $sport = null): void
    {
        $this->recordings = $this->source->recordings;
        $known = $this->source->traces[$id];
        $this->source->traces[$id] = new Trace(
            $known->source,
            $known->id,
            $known->at,
            $sport ?? $known->sport,
            $known->lines,
            $known->revision,
            $endedAt,
            $isOff,
        );
    }

    private function show(bool $shown): void
    {
        $result = $this->pipelines->run(ShowOnSite::class, new PlacesOnSite($shown));
        Assert::isInstanceOf($result, ShownSitePlaces::class);
        Assert::same($result->state !== null, $shown);
    }

    private function renew(): SitePlacesRenewed
    {
        $renewed = $this->pipelines->run(RenewSitePlaces::class, new RenewDueSitePlaces());
        Assert::isInstanceOf($renewed, SitePlacesRenewed::class);

        return $renewed;
    }

    private function state(): ?SiteState
    {
        $shown = $this->pipelines->run(ShowSitePlaces::class, new SitePlacesQuery());
        Assert::isInstanceOf($shown, ShownSitePlaces::class);

        return $shown->state;
    }

    private function places(): SitePlaces
    {
        $places = $this->visited();
        Assert::notNull($places);

        return $places;
    }

    private function visited(): ?SitePlaces
    {
        $shown = $this->pipelines->run(ShowPublicPlaces::class, new PublicPlacesQuery());
        Assert::isInstanceOf($shown, ShownPublicPlaces::class);

        return $shown->places;
    }

    /** @param list<SiteArea|SiteSummit> $shown */
    private static function names(array $shown): string
    {
        return implode(', ', array_column($shown, 'name'));
    }
}
