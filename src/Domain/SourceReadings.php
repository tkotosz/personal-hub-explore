<?php

declare(strict_types=1);

namespace App\Domain;

/** How far each source is read. */
interface SourceReadings
{
    public function of(Source $source): SourceReading;

    public function keep(SourceReading $reading): void;
}
