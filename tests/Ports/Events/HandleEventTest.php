<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\NoteOffSite\Data\OffSiteChange;
use App\Application\NoteOffSite\Data\OffSiteNoted;
use App\Application\NoteOffSite\NoteOffSite;
use App\Presentation\Events\HandleEvent;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: what the service `activities` announces made into the use case's command, and a
 * use case that broke thrown, so the message stays on the queue.
 */
final class HandleEventTest extends TestCase
{
    public function testWhatIsAnnouncedIsTheCommand(): void
    {
        $keptOff = StandIn::giving(new OffSiteNoted(true));
        $putBack = StandIn::giving(new OffSiteNoted(true));

        self::handler($keptOff)(new CloudEvent('e', 'activities', 'activities.activity.keptOffSite', ['id' => 'a1']));
        self::handler($putBack)(new CloudEvent('e', 'activities', 'activities.activity.putBackOnSite', ['id' => 'a2']));

        self::assertEquals(new OffSiteChange('a1', true), $keptOff->received());
        self::assertEquals(new OffSiteChange('a2', false), $putBack->received());
    }

    /** @param array<string, string> $data */
    #[TestWith(['activities.activity.renamed', ['id' => 'a3']])]
    #[TestWith(['activities.activity.keptOffSite', []])]
    public function testWhatIsNotForItIsLeftAlone(string $type, array $data): void
    {
        $never = StandIn::giving(new OffSiteNoted(true));

        self::handler($never)(new CloudEvent('e3', 'activities', $type, $data));

        $this->expectException(LogicException::class); // the use case never ran
        $never->received();
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('database down'), 'NoteIt');

        try {
            self::handler(StandIn::giving($broke))(
                new CloudEvent('e1', 'activities', 'activities.activity.keptOffSite', ['id' => 'a1']),
            );
            self::fail('The failure was swallowed');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('database down', $exception->getMessage());
        }
    }

    private static function handler(StandIn $answer): HandleEvent
    {
        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([NoteOffSite::class => $answer]),
        ])->get(HandleEvent::class);
    }
}
