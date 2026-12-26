<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Cli\Worker;

use App\Domain\Regions;
use App\Infrastructure\InMemory\InMemoryTraceSource;
use App\Presentation\Cli\Worker\Schedule;
use App\Tests\Support\TestClock;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** When the worker looks for something to read. */
final class ScheduleTest extends TestCase
{
    public function testItLooksOnceAMinute(): void
    {
        $container = TestContainer::create();
        $schedule = $container->get(Schedule::class);
        $source = $container->get(InMemoryTraceSource::class);
        $source->answers = false;
        $clock = $container->get(TestClock::class);
        $schedule->look();
        self::assertSame(2, $source->read, 'the activities and the photos');

        $clock->pass(15 * 60 - 1);
        $schedule->look();
        $clock->pass(59);
        $schedule->look();
        self::assertSame(2, $source->read, 'due since a moment, but the last look was not a minute ago');

        $clock->pass(1);
        $schedule->look();
        self::assertSame(4, $source->read);
    }

    public function testALookThatBrokeIsTriedAgainAtOnce(): void
    {
        $regions = $this->createMock(Regions::class);
        $regions->expects($this->exactly(2))->method('readings')->willThrowException(new RuntimeException('Down'));
        $schedule = TestContainer::create([Regions::class => $regions])->get(Schedule::class);

        foreach ([1, 2] as $round) {
            try {
                $schedule->look();
                self::fail("Round $round worked");
            } catch (RuntimeException $exception) {
                self::assertSame('Down', $exception->getMessage());
            }
        }
    }
}
