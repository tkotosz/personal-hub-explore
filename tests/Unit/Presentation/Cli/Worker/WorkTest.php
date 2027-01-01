<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Cli\Worker;

use App\Infrastructure\InMemory\InMemoryTraceSource;
use App\Presentation\Cli\Worker\Work;
use App\Presentation\Cli\Worker\WorkerInput;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Inbox;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;

/** The worker's round. */
final class WorkTest extends TestCase
{
    /** What is kept off the owner's site is then noticed by the reading, as without events. */
    public function testItReadsWhileTheBrokerIsDown(): void
    {
        $asked = 0;
        $container = TestContainer::create([
            Inbox::class => static function (Container $c) use (&$asked): Inbox {
                return new Inbox(static function () use (&$asked): never {
                    ++$asked;
                    throw new RuntimeException('No broker');
                }, $c->get(HandleEvent::class));
            },
        ]);

        $rounds = $container->get(Work::class)(new WorkerInput(once: true));
        while ($rounds->valid()) {
            $rounds->next();
        }

        self::assertSame(1, $asked);
        self::assertSame(2, $container->get(InMemoryTraceSource::class)->read, 'the activities and the photos');
    }
}
