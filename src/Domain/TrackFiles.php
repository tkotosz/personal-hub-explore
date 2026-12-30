<?php

declare(strict_types=1);

namespace App\Domain;

/** GPX files on the web. */
interface TrackFiles
{
    /**
     * @return list<list<array{float, float}>> its lines, latitudes and longitudes in degrees; none when it is no GPX
     * @throws SourceUnavailable when nothing is there, or it can't be reached
     */
    public function read(WebAddress $address): array;
}
