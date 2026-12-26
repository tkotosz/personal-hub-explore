<?php

declare(strict_types=1);

namespace App\Domain;

/** How much someone was at a place. */
final readonly class Presence
{
    public function __construct(
        /** Something was there, or the owner said so. */
        public bool $visited,
        public int $days,
        public int $activities,
        public int $photos,
        public ?Day $firstDay,
        public ?Day $lastDay,
        public ?Mark $mark,
    ) {
    }

    /** Not there, but something was inside the border of the town: the numbers are those of passing through. */
    public function isPassed(): bool
    {
        return !$this->visited && $this->days > 0;
    }

    /** @param bool $toldSo whether the owner's word makes it visited */
    public static function inTown(?TownDays $days, ?Mark $mark, bool $toldSo): self
    {
        return new self(
            $days?->isVisit() === true || $toldSo,
            $days->days ?? 0,
            $days->activities ?? 0,
            $days->photos ?? 0,
            $days?->firstDay,
            $days?->lastDay,
            $mark,
        );
    }

    /**
     * @param list<VisitedDay> $days
     * @param bool $toldSo whether the owner's word makes it visited
     */
    public static function during(array $days, ?Mark $mark, bool $toldSo): self
    {
        $activities = $dates = [];
        $photos = 0;
        foreach ($days as $day) {
            $dates[$day->day->asString()] = $day->day;
            $activities += array_fill_keys($day->activities, true);
            $photos += $day->photos;
        }
        ksort($dates);

        return new self(
            $dates !== [] || $toldSo,
            count($dates),
            count($activities),
            $photos,
            array_first($dates),
            array_last($dates),
            $mark,
        );
    }
}
