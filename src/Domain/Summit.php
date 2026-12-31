<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A peak or pass that activities reached, with each time one did. */
final readonly class Summit
{
    /** @param non-empty-list<SummitReached> $visits the latest first */
    private function __construct(public Peak $peak, public array $visits)
    {
    }

    /**
     * @param list<SummitReached> $visits
     * @return list<self> each summit once, the one that was new most recently first
     */
    public static function all(array $visits): array
    {
        $byPeak = [];
        foreach ($visits as $visit) {
            $byPeak[$visit->peak->id->asString()][] = $visit;
        }
        $summits = [];
        foreach ($byPeak as $visits) {
            usort($visits, static fn (SummitReached $a, SummitReached $b): int => $b->at <=> $a->at);
            $summits[] = new self($visits[0]->peak, $visits);
        }
        usort($summits, static fn (self $a, self $b): int
            => [$b->firstVisitAt(), $a->peak->id->asString()] <=> [$a->firstVisitAt(), $b->peak->id->asString()]);

        return $summits;
    }

    public function firstVisitAt(): DateTimeImmutable
    {
        return $this->visits[count($this->visits) - 1]->at;
    }

    public function lastVisitAt(): DateTimeImmutable
    {
        return $this->visits[0]->at;
    }
}
