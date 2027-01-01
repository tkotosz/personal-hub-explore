<?php

declare(strict_types=1);

namespace App\Domain;

/** Every activity and photo that was looked up, with what it was in. */
interface Visits
{
    /** @return array<string, string> what is known of each activity or photo (`Trace::fingerprint()`), by its id */
    public function fingerprints(Source $source): array;

    /** @param list<Seen> $seen each in place of what was known of it */
    public function keep(array $seen): void;

    /** @param list<string> $ids gone at their source */
    public function forget(Source $source, array $ids): void;

    /**
     * Every activity there is, looked up or not: when it was, whether it was virtual, and whether it is kept off the
     * owner's site. In place of those known before. A virtual one is not on the site from then on, whatever is known of
     * where it was.
     *
     * @param list<Trace> $activities
     */
    public function noteActivities(array $activities): void;

    /**
     * The owner keeps it off their site, told before the next list of activities. One that was in no list yet is left
     * alone.
     */
    public function keepOffSite(string $activity): void;

    /**
     * Another one when something may have to leave the owner's site, or may come back to it: an activity is kept off,
     * is put back, was virtual or was at another time; one comes whose end is not known yet, or its end becomes known;
     * an activity or a photo is gone, or is another one now. Something new that is over is no reason: it comes with the
     * night.
     */
    public function siteVersion(): string;

    /** @return list<VisitedDay> a day in two regions twice; in no particular order */
    public function days(Filter $filter, ?CountryCode $country = null): array;

    /** @return list<DayThere> the latest first */
    public function daysIn(PlaceId $region, Filter $filter, int $first, int $offset): array;

    /**
     * The countries and regions some activities or photos were in, by their id; one that was nowhere, or was not looked
     * up, is left out.
     *
     * @param list<string> $ids
     * @return array<string, list<Visit>>
     */
    public function of(Source $source, array $ids): array;

    /** @return list<TownDays> a town that was reached and at another time not twice; in no particular order */
    public function towns(Filter $filter, ?CountryCode $country = null): array;

    /** @return list<DayThere> those the town was reached, or those elsewhere in it; the latest first */
    public function daysInTown(PlaceId $town, bool $reached, Filter $filter, int $first, int $offset): array;

    /**
     * The towns activities reached, by the activity's id, in the order it went into them; none for one that reached
     * none. One that was not looked up is left out.
     *
     * @param ?list<string> $activities null: every activity
     * @return array<string, list<TownReached>>
     */
    public function reached(?array $activities): array;

    /**
     * The summits activities reached, by the activity's id, in the order it reached them; none for one that reached
     * none. One that was not looked up is left out.
     *
     * @param ?list<string> $activities null: every activity
     * @return array<string, list<SummitReached>>
     */
    public function summitsReached(?array $activities): array;

    /**
     * The visits to some peaks, by the id of the activity or photo that reached them.
     *
     * @param list<MapId> $peaks
     * @return array<string, list<SummitVisit>>
     */
    public function toPeaks(Source $source, array $peaks): array;

    /** @return list<SummitDay> each day of each summit an activity or a photo reached; in no particular order */
    public function summitDays(Filter $filter): array;

    /** @return array<string, int> how many activities of each sport were somewhere, the most frequent one first */
    public function sports(): array;

    public function firstDay(): ?Day;
}
