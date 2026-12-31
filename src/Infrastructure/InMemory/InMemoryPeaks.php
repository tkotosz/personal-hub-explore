<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Area;
use App\Domain\CountryCode;
use App\Domain\MapId;
use App\Domain\MapReading;
use App\Domain\Peak;
use App\Domain\Peaks;
use DateTimeImmutable;

/** The peaks in memory: for the tests. */
final class InMemoryPeaks implements Peaks
{
    /** @var array<string, MapReading> by country */
    private array $readings = [];

    /** @var array<string, array<string, Peak>> by country and id */
    private array $peaks = [];

    /** @var array<string, MapId> every one there ever was */
    private array $known = [];

    public function readings(): array
    {
        ksort($this->readings);

        return array_values($this->readings);
    }

    public function keep(CountryCode $country, array $peaks, DateTimeImmutable $readAt): void
    {
        $code = $country->asString();
        $this->peaks[$code] = [];
        foreach ($peaks as $peak) {
            $this->peaks[$code][$peak->id->asString()] = $peak;
            $this->known[$peak->id->asString()] = $peak->id;
        }
        ksort($this->peaks[$code]);
        $this->readings[$code] = new MapReading($country, $readAt);
    }

    public function failed(CountryCode $country, DateTimeImmutable $at): void
    {
        $readAt = ($this->readings[$country->asString()] ?? null)?->readAt;
        $this->readings[$country->asString()] = new MapReading($country, $readAt, $at);
    }

    public function version(): string
    {
        return $this->peaks === [] ? '' : hash('xxh128', serialize($this->peaks));
    }

    public function countOf(CountryCode $country): int
    {
        return count($this->peaks[$country->asString()] ?? []);
    }

    public function in(CountryCode $country): array
    {
        return array_values($this->peaks[$country->asString()] ?? []);
    }

    public function near(Area $area): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (Peak $peak): bool => $area->holds($peak->position->latitude, $peak->position->longitude),
        ));
    }

    public function gone(): array
    {
        return array_values(array_diff_key($this->known, $this->all()));
    }

    /** @return array<string, Peak> by id */
    private function all(): array
    {
        $all = array_merge(...array_values($this->peaks));
        ksort($all);

        return $all;
    }
}
