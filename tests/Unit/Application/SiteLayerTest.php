<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\SiteLayer;
use App\Domain\CountryCode;
use App\Domain\Mark;
use App\Domain\Marks;
use App\Domain\Place;
use App\Domain\SiteMap;
use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\SourceReadings;
use App\Infrastructure\InMemory\InMemorySiteMap;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** Two make the places on the owner's site at the same time. */
final class SiteLayerTest extends TestCase
{
    /** What the owner says while one waits for another is in what it makes: it would put the older ones back otherwise. */
    public function testWhatIsSaidWhileItWaitsCounts(): void
    {
        $site = new InMemorySiteMap();
        $container = TestContainer::create([SiteMap::class => $site]);
        $marks = $container->get(Marks::class);
        $at = new DateTimeImmutable('2026-05-10T12:00:00Z');
        $container->get(SourceReadings::class)->keep(
            new SourceReading(Source::Activity, $at, $at, version: SourceReading::WITH_OFF_SITE),
        );
        [$west, $east] = [new Place(CountryCode::fromTrusted('XW')), new Place(CountryCode::fromTrusted('XE'))];
        $layer = $container->get(SiteLayer::class);
        $marks->put(Mark::been($west, null));
        $marks->put(Mark::been($east, null));
        $site->show();

        $site->meanwhile = static fn () => $marks->put(Mark::notBeen($west));
        $layer->renew();
        self::assertSame(['Eastland'], array_column($site->places()->countries ?? [], 'name'));
        $site->meanwhile = null;
        self::assertNull($layer->renewDue(), 'made with all that was said');

        $marks->put(Mark::been($west, null));
        $site->meanwhile = static fn () => $marks->put(Mark::notBeen($east));
        $layer->renewDue();
        self::assertSame(['Westland'], array_column($site->places()->countries ?? [], 'name'));
        $site->meanwhile = null;
        self::assertNull($layer->renewDue());
    }
}
