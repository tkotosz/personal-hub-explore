<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\CountryCode;
use App\Domain\Day;
use App\Domain\DayThere;
use App\Domain\Filter;
use App\Domain\PlaceId;
use App\Domain\Seen;
use App\Domain\Source;
use App\Domain\SummitDay;
use App\Domain\SummitReached;
use App\Domain\SummitVisit;
use App\Domain\TownDays;
use App\Domain\TownReached;
use App\Domain\TownVisit;
use App\Domain\Trace;
use App\Domain\Visit;
use App\Domain\VisitedDay;
use App\Domain\Visits;
use DateTimeImmutable;

/** The visits in memory: for the tests. */
final class InMemoryVisits implements Visits
{
    /** @var array<string, Seen> by source and id */
    private array $seen = [];

    /** @var array<string, Trace> every activity, by id */
    private array $activities = [];

    /** How often something known was found to be another one, or gone. */
    private int $changes = 0;

    /** @return list<Visit> what an activity or a photo was in */
    public function placesOf(string $id): array
    {
        return array_find($this->seen, static fn (Seen $one): bool => $one->id === $id)->visits ?? [];
    }

    /** @return list<TownVisit> */
    public function townsOf(string $id): array
    {
        return array_find($this->seen, static fn (Seen $one): bool => $one->id === $id)->towns ?? [];
    }

    /** @return list<SummitVisit> */
    public function summitsOf(string $id): array
    {
        return array_find($this->seen, static fn (Seen $one): bool => $one->id === $id)->summits ?? [];
    }

    public function fingerprints(Source $source): array
    {
        $fingerprints = [];
        foreach ($this->seen as $one) {
            if ($one->source === $source) {
                $fingerprints[$one->id] = $one->fingerprint;
            }
        }

        return $fingerprints;
    }

    public function keep(array $seen): void
    {
        foreach ($seen as $one) {
            $this->changes += isset($this->seen[$one->source->value . ' ' . $one->id]) ? 1 : 0;
            $this->seen[$one->source->value . ' ' . $one->id] = $one;
        }
        uasort($this->seen, static fn (Seen $a, Seen $b): int => [$a->at, $a->id] <=> [$b->at, $b->id]);
    }

    public function forget(Source $source, array $ids): void
    {
        foreach ($ids as $id) {
            $this->changes += isset($this->seen[$source->value . ' ' . $id]) ? 1 : 0;
            unset($this->seen[$source->value . ' ' . $id]);
        }
    }

    public function noteActivities(array $activities): void
    {
        $known = $this->activities;
        $this->activities = array_column($activities, null, 'id');
        $this->changes += count(array_diff_key($known, $this->activities));
    }

    public function keepOffSite(string $activity): void
    {
        $known = $this->activities[$activity] ?? null;
        if ($known !== null) {
            $this->activities[$activity] = $known->offSite();
        }
    }

    public function siteVersion(): string
    {
        $offSite = [];
        foreach ($this->activities as $activity) {
            if ($activity->isOffSite || $activity->isVirtual() || $activity->endedAt === null) {
                $offSite[] = "$activity->id " . ($activity->isOffSite ? 'off' : 'on')
                    . ($activity->isVirtual() ? ' virtual' : '')
                    . " {$activity->at->format('U')} {$activity->endedAt?->format('U')}";
            }
        }
        sort($offSite);

        return "$this->changes " . implode(',', $offSite);
    }

    public function days(Filter $filter, ?CountryCode $country = null): array
    {
        $days = [];
        foreach ($this->taken($filter) as $one) {
            foreach ($one->visits as $visit) {
                if ($country === null || $visit->country->equals($country)) {
                    $place = $visit->country->asString() . ' ' . ($visit->region?->asString() ?? '');
                    $days["$place {$one->day->asString()}"][] = [$visit, $one];
                }
            }
        }

        return array_values(array_map(static function (array $visits): VisitedDay {
            [$visit, $first] = $visits[0];
            $seen = array_column($visits, 1);

            return new VisitedDay(
                $visit->country,
                $visit->region,
                $first->day,
                self::ids($seen, Source::Activity),
                count(self::ids($seen, Source::Photo)),
            );
        }, $days));
    }

    public function daysIn(PlaceId $region, Filter $filter, int $first, int $offset): array
    {
        return $this->page($filter, static fn (Seen $one): bool => array_any(
            $one->visits,
            static fn (Visit $visit): bool => $visit->region?->equals($region) === true,
        ), $first, $offset);
    }

    /**
     * @param callable(Seen): bool $wasThere
     * @return list<DayThere>
     */
    private function page(Filter $filter, callable $wasThere, int $first, int $offset): array
    {
        $days = [];
        foreach ($this->taken($filter) as $one) {
            if ($wasThere($one)) {
                $days[$one->day->asString()][] = $one;
            }
        }
        krsort($days);

        return array_values(array_map(static fn (array $seen): DayThere => new DayThere(
            $seen[0]->day,
            self::ids($seen, Source::Activity),
            self::ids($seen, Source::Photo),
        ), array_slice($days, $offset, $first)));
    }

    public function of(Source $source, array $ids): array
    {
        $visits = [];
        foreach ($this->seen as $one) {
            if ($one->source === $source && $one->visits !== [] && in_array($one->id, $ids, true)) {
                $visits[$one->id] = $one->visits;
            }
        }

        return $visits;
    }

    public function towns(Filter $filter, ?CountryCode $country = null): array
    {
        $towns = [];
        foreach ($this->taken($filter) as $one) {
            foreach ($one->towns as $visit) {
                if ($country === null || $visit->place->country->equals($country)) {
                    $id = $visit->place->id()?->asString() . ($visit->isReached() ? ' reached' : '');
                    $towns[$id][] = [$visit, $one];
                }
            }
        }

        return array_values(array_map(static function (array $visits): TownDays {
            $seen = array_column($visits, 1);
            $days = array_map(static fn (Seen $one): string => $one->day->asString(), $seen);

            return new TownDays(
                $visits[0][0]->place,
                $visits[0][0]->isReached(),
                count(array_unique($days)),
                count(self::ids($seen, Source::Activity)),
                count(self::ids($seen, Source::Photo)),
                Day::fromTrusted(min($days)),
                Day::fromTrusted(max($days)),
            );
        }, $towns));
    }

    public function daysInTown(PlaceId $town, bool $reached, Filter $filter, int $first, int $offset): array
    {
        return $this->page($filter, static fn (Seen $one): bool => array_any(
            $one->towns,
            static fn (TownVisit $visit): bool => $visit->isReached() === $reached
                && $visit->place->id()?->equals($town) === true,
        ), $first, $offset);
    }

    public function reached(?array $activities): array
    {
        $first = $reached = [];
        foreach ($this->seen as $one) {
            foreach ($one->source === Source::Activity ? $one->towns : [] as $visit) {
                if ($visit->reachedAt !== null) {
                    $id = $visit->place->id()?->asString() ?? '';
                    $first[$id] = min($first[$id] ?? $visit->reachedAt, $visit->reachedAt);
                }
            }
        }
        foreach ($this->seen as $one) {
            if ($one->source !== Source::Activity || !in_array($one->id, $activities ?? [$one->id], true)) {
                continue;
            }
            $reached[$one->id] = [];
            $visits = $one->towns;
            usort($visits, static fn (TownVisit $a, TownVisit $b): int => $a->enteredAt <=> $b->enteredAt);
            foreach ($visits as $visit) {
                $town = $visit->place->town;
                if ($visit->reachedAt !== null && $town !== null) {
                    $isFirst = $visit->reachedAt <= $first[$town->asString()];
                    $reached[$one->id][] = new TownReached($town, $visit->reachedAt, $isFirst);
                }
            }
        }

        return $reached;
    }

    public function summitsReached(?array $activities): array
    {
        $all = array_filter($this->seen, static fn (Seen $one): bool => $one->source === Source::Activity);
        $first = $reached = [];
        foreach ($all as $one) {
            foreach ($one->summits as $visit) {
                $id = $visit->peak->id->asString();
                $first[$id] = min($first[$id] ?? $visit->reachedAt, $visit->reachedAt);
            }
        }
        foreach ($all as $one) {
            if (in_array($one->id, $activities ?? [$one->id], true)) {
                $visits = $one->summits;
                usort($visits, static fn (SummitVisit $a, SummitVisit $b): int => $a->reachedAt <=> $b->reachedAt);
                $reached[$one->id] = array_map(static fn (SummitVisit $visit): SummitReached => new SummitReached(
                    $one->id,
                    $visit->peak,
                    $visit->reachedAt,
                    $visit->meters,
                    $visit->reachedAt <= $first[$visit->peak->id->asString()],
                ), $visits);
            }
        }

        return $reached;
    }

    public function toPeaks(Source $source, array $peaks): array
    {
        $visits = [];
        foreach ($this->seen as $one) {
            $toThem = array_filter(
                $one->source === $source ? $one->summits : [],
                static fn (SummitVisit $visit): bool => array_any($peaks, $visit->peak->id->equals(...)),
            );
            if ($toThem !== []) {
                $visits[$one->id] = array_values($toThem);
            }
        }

        return $visits;
    }

    public function summitDays(Filter $filter): array
    {
        $byDay = [];
        foreach ($this->let($filter) as $one) {
            foreach ($one->summits as $visit) {
                $byDay["{$visit->peak->id->asString()} {$one->day->asString()}"][] = [$one, $visit];
            }
        }

        return array_values(array_map(static function (array $visits): SummitDay {
            $seen = array_column($visits, 0);

            return new SummitDay(
                $visits[0][1]->peak,
                new DayThere($seen[0]->day, self::ids($seen, Source::Activity), self::ids($seen, Source::Photo)),
                min(array_map(
                    static fn (SummitVisit $visit): DateTimeImmutable => $visit->reachedAt,
                    array_column($visits, 1),
                )),
            );
        }, $byDay));
    }

    public function sports(): array
    {
        $sports = [];
        foreach ($this->taken(Filter::everything()) as $one) {
            if ($one->sport !== null) {
                $sports[$one->sport] = ($sports[$one->sport] ?? 0) + 1;
            }
        }
        ksort($sports);
        arsort($sports);

        return $sports;
    }

    public function firstDay(): ?Day
    {
        $days = array_map(static fn (Seen $one): string => $one->day->asString(), $this->taken(Filter::everything()));

        return $days === [] ? null : Day::fromTrusted(min($days));
    }

    /** @return list<Seen> what was somewhere */
    private function taken(Filter $filter): array
    {
        return array_values(array_filter($this->let($filter), static fn (Seen $one): bool => $one->visits !== []));
    }

    /** @return array<Seen> what a filter lets through, also what was nowhere */
    private function let(Filter $filter): array
    {
        return array_filter($this->seen, fn (Seen $one): bool => $filter->takes($one->source)
            && ($filter->sports === [] || in_array($one->sport, $filter->sports, true))
            && ($filter->from === null || !$one->day->isBefore($filter->from))
            && ($filter->to === null || !$filter->to->isBefore($one->day))
            && ($filter->siteUntil === null || $this->isForSite($one, $filter->siteUntil)));
    }

    private function isForSite(Seen $one, DateTimeImmutable $until): bool
    {
        if ($one->source === Source::Activity) {
            $activity = $this->activities[$one->id] ?? null;

            return $activity !== null && !$activity->isOffSite && !$activity->isVirtual()
                && $activity->endedAt !== null && $activity->endedAt <= $until;
        }

        return $one->at <= $until && !array_any(
            $this->activities,
            static fn (Trace $activity): bool => $one->at >= $activity->at
                && ($activity->endedAt === null || $one->at <= $activity->endedAt)
                && ($activity->isOffSite || $activity->endedAt === null || $activity->endedAt > $until),
        );
    }

    /**
     * @param array<Seen> $seen
     * @return list<string>
     */
    private static function ids(array $seen, Source $source): array
    {
        $of = array_filter($seen, static fn (Seen $one): bool => $one->source === $source);

        return array_values(array_map(static fn (Seen $one): string => $one->id, $of));
    }
}
