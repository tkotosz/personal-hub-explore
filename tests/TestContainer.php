<?php

declare(strict_types=1);

namespace App\Tests;

use App\Domain\Countries;
use App\Domain\CountryCode;
use App\Domain\IgnoredPhotos;
use App\Domain\MapRoutes;
use App\Domain\MapSearch;
use App\Domain\Marks;
use App\Domain\Peaks;
use App\Domain\PeakSource;
use App\Domain\PickedCountries;
use App\Domain\Regions;
use App\Domain\RegionSource;
use App\Domain\SiteMap;
use App\Domain\SourceReadings;
use App\Domain\Spots;
use App\Domain\Towns;
use App\Domain\TownSource;
use App\Domain\TraceSource;
use App\Domain\TrackFiles;
use App\Domain\Visits;
use App\Infrastructure\InMemory\InMemoryIgnoredPhotos;
use App\Infrastructure\InMemory\InMemoryMapRoutes;
use App\Infrastructure\InMemory\InMemoryMapSearch;
use App\Infrastructure\InMemory\InMemoryMarks;
use App\Infrastructure\InMemory\InMemoryPeaks;
use App\Infrastructure\InMemory\InMemoryPeakSource;
use App\Infrastructure\InMemory\InMemoryRegions;
use App\Infrastructure\InMemory\InMemoryRegionSource;
use App\Infrastructure\InMemory\InMemorySiteMap;
use App\Infrastructure\InMemory\InMemorySourceReadings;
use App\Infrastructure\InMemory\InMemorySpots;
use App\Infrastructure\InMemory\InMemoryTowns;
use App\Infrastructure\InMemory\InMemoryTownSource;
use App\Infrastructure\InMemory\InMemoryTraceSource;
use App\Infrastructure\InMemory\InMemoryTrackFiles;
use App\Infrastructure\InMemory\InMemoryVisits;
use App\Tests\Support\InventedWorld;
use App\Tests\Support\TestClock;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * stores in place of PostgreSQL, an invented world in place of the real one (`InventedWorld`),
 * activities and photos a test makes up, a clock the tests set, and an SQLite database in memory with
 * the service's tables for what reads the database directly (health, metrics): what the application
 * tests (Behat calls `create()` for each scenario, behat.php), the port tests and the end-to-end tests
 * run on.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $map = InventedWorld::map();
        $towns = InventedWorld::townsOnMap();
        $peaks = InventedWorld::peaksOnMap();
        $traces = new InMemoryTraceSource();
        $search = new InMemoryMapSearch();
        $routes = new InMemoryMapRoutes();
        $files = new InMemoryTrackFiles();
        $spots = new InMemorySpots();
        $clock = new TestClock();

        return Kernel::boot(dirname(__DIR__), [
            Countries::class => InventedWorld::countries(),
            Regions::class => new InMemoryRegions(),
            Visits::class => new InMemoryVisits(),
            Marks::class => new InMemoryMarks(),
            IgnoredPhotos::class => new InMemoryIgnoredPhotos(),
            SourceReadings::class => new InMemorySourceReadings(),
            InMemorySpots::class => $spots,
            Spots::class => $spots,
            SiteMap::class => new InMemorySiteMap(),
            InMemoryMapSearch::class => $search,
            MapSearch::class => $search,
            InMemoryMapRoutes::class => $routes,
            MapRoutes::class => $routes,
            InMemoryTrackFiles::class => $files,
            TrackFiles::class => $files,
            InMemoryRegionSource::class => $map,
            RegionSource::class => $map,
            Towns::class => new InMemoryTowns(),
            Peaks::class => new InMemoryPeaks(),
            PickedCountries::class => new PickedCountries(
                [CountryCode::fromTrusted('XW')],
                [CountryCode::fromTrusted('XW')],
            ),
            InMemoryPeakSource::class => $peaks,
            PeakSource::class => $peaks,
            InMemoryTownSource::class => $towns,
            TownSource::class => $towns,
            InMemoryTraceSource::class => $traces,
            TraceSource::class => $traces,
            TestClock::class => $clock,
            ClockInterface::class => $clock,
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the metrics endpoint reads. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE seen (source TEXT, id TEXT)');
        $pdo->exec('CREATE TABLE region_readings (country TEXT, read_at TEXT, failed_at TEXT)');
        $pdo->exec('CREATE TABLE towns (id TEXT)');
        $pdo->exec('CREATE TABLE town_readings (country TEXT, read_at TEXT, failed_at TEXT)');
        $pdo->exec('CREATE TABLE landmarks (layer TEXT, gone BOOLEAN)');
        $pdo->exec('CREATE TABLE landmark_readings (failed_at TEXT)');
        $pdo->exec('CREATE TABLE source_readings (source TEXT, problem TEXT)');
        $pdo->exec('CREATE TABLE site_places (places TEXT)');

        return $pdo;
    }
}
