<?php

declare(strict_types=1);

namespace App\Domain;

/** What the activities and the photos are looked up in: the borders of the regions and of the towns, and the peaks. */
final readonly class Borders
{
    /** Another one with each change of when a summit counts (`SummitFinder`), so that all is looked up again. */
    private const string RULE = 'wide-passes';

    public function __construct(private Regions $regions, private Towns $towns, private Peaks $peaks)
    {
    }

    /** Another one when any border or peak changed, or when a peak counts: what was found in others is out of date. */
    public function version(): string
    {
        $peaks = $this->peaks->version();
        $rule = $peaks === '' ? '' : self::RULE;

        return trim("{$this->regions->version()} {$this->towns->version()} $peaks $rule");
    }
}
