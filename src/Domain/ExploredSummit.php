<?php

declare(strict_types=1);

namespace App\Domain;

/** A peak or pass an activity or a photo reached, with the days one did. */
final readonly class ExploredSummit
{
    /** @param list<DayThere> $days the latest first; none when only photos reached it, and they do not count */
    private function __construct(public Peak $peak, public array $days, public bool $ignoresPhotos)
    {
    }

    /**
     * @param list<SummitDay> $days
     * @param list<Peak> $ignored the summits whose photos do not count
     * @return list<self> each summit once: the one that was new most recently first, those not reached at the end
     */
    public static function all(array $days, array $ignored): array
    {
        $byPeak = [];
        foreach ($days as $day) {
            $byPeak[$day->peak->id->asString()][] = $day;
        }
        $summits = [];
        foreach ($byPeak as $id => $days) {
            $peak = $days[0]->peak;
            // the map may have the summit under another id by now
            $ignoresPhotos = array_any($ignored, $peak->isTheSummit(...));
            if ($ignoresPhotos) {
                $days = array_filter($days, static fn (SummitDay $day): bool => $day->day->activities !== []);
            }
            // by the day, not by the time: a day is the one an activity began on, and that can be a night before
            usort($days, static fn (SummitDay $a, SummitDay $b): int
                => $b->day->day->asString() <=> $a->day->day->asString());
            $first = array_last($days);
            $summits[] = [
                [$first?->day->day->asString(), $first?->reachedAt],
                $id,
                new self($peak, array_map(static fn (SummitDay $day): DayThere => new DayThere(
                    $day->day->day,
                    $day->day->activities,
                    $ignoresPhotos ? [] : $day->day->photos,
                ), $days), $ignoresPhotos),
            ];
        }
        usort($summits, static fn (array $a, array $b): int => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        return array_column($summits, 2);
    }

    public function isReached(): bool
    {
        return $this->days !== [];
    }

    public function firstDay(): ?Day
    {
        return array_last($this->days)?->day;
    }

    public function lastDay(): ?Day
    {
        return array_first($this->days)?->day;
    }

    public function activityCount(): int
    {
        return array_sum(array_map(static fn (DayThere $day): int => count($day->activities), $this->days));
    }

    public function photoCount(): int
    {
        return array_sum(array_map(static fn (DayThere $day): int => count($day->photos), $this->days));
    }
}
