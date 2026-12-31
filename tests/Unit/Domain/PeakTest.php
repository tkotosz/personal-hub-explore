<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidValue;
use App\Domain\MapId;
use App\Domain\Peak;
use App\Domain\PeakKind;
use App\Domain\Position;
use App\Tests\Support\InventedWorld;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PeakTest extends TestCase
{
    public function testNeedsAName(): void
    {
        [$id, $here] = [MapId::fromTrusted('node/1'), Position::fromTrusted(10.5, 21.0)];
        $peak = Peak::from($id, PeakKind::Pass, ' Low Gap ', null, $here);

        self::assertInstanceOf(Peak::class, $peak);
        self::assertSame('Low Gap', $peak->name);
        self::assertInstanceOf(InvalidValue::class, Peak::from($id, PeakKind::Peak, '  ', null, $here));
        self::assertInstanceOf(InvalidValue::class, Peak::from($id, PeakKind::Peak, str_repeat('a', 201), null, $here));
        $this->expectException(RuntimeException::class);
        Peak::fromTrusted($id, PeakKind::Peak, '', null, $here);
    }

    /** @return iterable<string, array{string, float, bool}> */
    public static function others(): iterable
    {
        yield 'the same name' => ['Kettle Hill', 0.0035, true];
        yield 'the same name, too far' => ['Kettle Hill', 0.0037, false];
        yield 'one name in the other, in two languages' => ['KETTLE-HILL / Teakogel', 0.001, true];
        yield 'only one word the same' => ['Kettle Rock', 0.001, false];
        yield 'another name' => ['Lantern Rock', 0.0, false];
    }

    #[DataProvider('others')]
    public function testTheSameSummitTwiceOnTheMap(string $name, float $north, bool $isSame): void
    {
        $hill = InventedWorld::peakAt(1, 'Kettle Hill', [10.5, 21.0]);
        $other = InventedWorld::peakAt(2, $name, [10.5 + $north, 21.0]);

        self::assertSame($isSame, $hill->isSameSummitAs($other));
        self::assertSame($isSame, $other->isSameSummitAs($hill));
    }
}
