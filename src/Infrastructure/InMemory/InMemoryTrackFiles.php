<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\SourceUnavailable;
use App\Domain\TrackFiles;
use App\Domain\WebAddress;

/** The files a test makes up. */
final class InMemoryTrackFiles implements TrackFiles
{
    /** @var array<string, list<list<array{float, float}>>> by their address */
    public array $files = [];

    public function read(WebAddress $address): array
    {
        return $this->files[$address->asString()] ?? throw new SourceUnavailable('There is no such file.');
    }
}
