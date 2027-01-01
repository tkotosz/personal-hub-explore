<?php

declare(strict_types=1);

namespace App\Domain;

/** A summit the owner was on, as their site shows it: without its id and its days. */
final readonly class SiteSummit
{
    public function __construct(
        public string $name,
        public bool $isPass,
        /** Meters above sea level; null when the map does not say. */
        public ?int $elevation,
        public float $latitude,
        public float $longitude,
    ) {
    }

    public static function of(Peak $peak): self
    {
        return new self(
            $peak->name,
            $peak->kind === PeakKind::Pass,
            $peak->elevation,
            $peak->position->latitude,
            $peak->position->longitude,
        );
    }
}
