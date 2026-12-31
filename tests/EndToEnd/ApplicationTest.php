<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Domain\Source;
use App\Domain\Trace;
use App\Infrastructure\InMemory\InMemoryTraceSource;
use App\Presentation\Cli\Worker\Schedule;
use App\Tests\Support\InventedWorld;
use App\Tests\Support\TestClock;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = (string) $kernel->handle(Requests::get('/metrics'))->getBody();

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("explore_seen{source=\"photo\"} 0\n", $metrics);
        self::assertStringContainsString("explore_countries_waiting 0\n", $metrics);
        self::assertStringContainsString("explore_readings_failing 0\n", $metrics);
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    /** The worker finds the country, reads its regions a minute later then its towns and its peaks, and then knows them too. */
    public function testWhatTheWorkerReadsIsShownByTheApi(): void
    {
        $kernel = TestContainer::kernel();
        $container = $kernel->container();
        $at = new DateTimeImmutable('2026-05-01T12:00:00Z');
        $point = static fn (string $place): array => [...InventedWorld::place($place), $at->getTimestamp()];
        $container->get(InMemoryTraceSource::class)->traces = [
            'a1' => new Trace(Source::Activity, 'a1', $at, 'cycling', [[
                $point('Northtown'),
                $point('Southtown'),
            ]]),
            'a2' => new Trace(Source::Activity, 'a2', $at, 'virtual_ride', [[$point('Easttown')]]),
            'p1' => new Trace(Source::Photo, 'p1', $at, null, [[$point('Northtown')]]),
        ];
        foreach ([1, 2, 3, 4] as $look) {
            $container->get(Schedule::class)->look();
            $container->get(TestClock::class)->pass(60);
        }

        $answer = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ exploreCountries { name regionCount visitedRegionCount townCount visitedTownCount '
                . 'regions { name dayCount days { nodes { activities { id } photoIds } } } } }',
        ]));

        self::assertSame(['data' => ['exploreCountries' => [[
            'name' => 'Westland',
            'regionCount' => 2,
            'visitedRegionCount' => 2,
            'townCount' => 3,
            'visitedTownCount' => 2,
            'regions' => [
                [
                    'name' => 'North',
                    'dayCount' => 1,
                    'days' => ['nodes' => [['activities' => [['id' => 'a1']], 'photoIds' => ['p1']]]],
                ],
                [
                    'name' => 'South',
                    'dayCount' => 1,
                    'days' => ['nodes' => [['activities' => [['id' => 'a1']], 'photoIds' => []]]],
                ],
            ],
        ]]]], Responses::json($answer));
    }
}
