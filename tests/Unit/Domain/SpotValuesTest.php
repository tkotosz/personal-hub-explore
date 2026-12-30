<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Folded;
use App\Domain\InvalidValue;
use App\Domain\MapId;
use App\Domain\Position;
use App\Domain\SpotName;
use App\Domain\SpotNote;
use App\Domain\Uuid;
use App\Domain\WebAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** The values of a spot: what each accepts, and how it is written. */
final class SpotValuesTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function addresses(): iterable
    {
        $video = 'https://www.youtube.com/watch?v=abc_-1';
        yield 'as it is' => ['https://example.com/a?b=1&c=2', 'https://example.com/a?b=1&c=2', 'example.com'];
        yield 'without a path' => [' HTTPS://Example.COM ', 'https://example.com/', 'example.com'];
        yield 'with a port' => ['http://www.example.com:81/A', 'http://www.example.com:81/A', 'example.com'];
        yield 'tracked' => [
            'https://example.com/a?utm_source=x&b=1&fbclid=2#top',
            'https://example.com/a?b=1',
            'example.com',
        ];
        yield 'YouTube' => ["$video&si=me&feature=share", $video, 'youtube'];
        yield 'YouTube, short' => ['https://youtu.be/abc_-1?si=me', $video, 'youtube'];
        yield 'YouTube, from a moment on' => ['https://youtu.be/abc_-1?t=61', "$video&t=61", 'youtube'];
        yield 'YouTube, on the phone' => ['http://m.youtube.com/watch?v=abc_-1', $video, 'youtube'];
        yield 'a Short' => ['https://youtube.com/shorts/abc_-1?feature=share', $video, 'youtube'];
        yield 'a channel' => ['https://youtube.com/@somebody', 'https://www.youtube.com/@somebody', 'youtube'];
        yield 'TikTok' => [
            'https://www.tiktok.com/@somebody/video/1?is_from_webapp=1&sender_device=pc',
            'https://www.tiktok.com/@somebody/video/1',
            'tiktok',
        ];
        yield 'TikTok, short' => ['https://vm.tiktok.com/ZMabc/?k=1', 'https://vm.tiktok.com/ZMabc/', 'tiktok'];
        yield 'Instagram' => [
            'https://www.instagram.com/reel/abc/?igsh=me&img_index=2',
            'https://www.instagram.com/reel/abc/?img_index=2',
            'instagram',
        ];
        yield 'not TikTok' => ['https://nottiktok.com/a?b=1', 'https://nottiktok.com/a?b=1', 'nottiktok.com'];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsWrittenInOneWay(string $given, string $written, string $site): void
    {
        $address = WebAddress::from($given);

        self::assertInstanceOf(WebAddress::class, $address);
        self::assertSame($written, $address->asString());
        self::assertSame($site, $address->site());
        self::assertTrue($address->equals(WebAddress::fromTrusted($written)), 'written once more it stays');
    }

    /** @return iterable<array{string}> */
    public static function noAddresses(): iterable
    {
        yield [''];
        yield ['example.com/a'];
        yield ['javascript:alert(1)'];
        yield ['https://localhost/a'];
        yield ['https://me:secret@example.com/'];
        yield ['https://example.com/a b'];
        yield ['https://example.com/"a'];
        yield ['http://'];
        yield ['https://example.com/' . str_repeat('a', 2000)];
    }

    #[DataProvider('noAddresses')]
    public function testWhatIsNoAddress(string $given): void
    {
        self::assertEquals(
            new InvalidValue('there', 'INVALID', 'This is no web address (https://...).'),
            WebAddress::from($given, 'there'),
        );
    }

    /** @return iterable<array{string, string, bool, bool}> two names, whether they are the same, and alike */
    public static function names(): iterable
    {
        yield ['Lake Bled', 'lake-bled', true, true];
        yield ['Őr-hegy', 'Or hegy', true, true];
        yield ['Μετέωρα', 'Meteora', true, true];
        yield ['Bled', 'Lake Bled', false, true];
        yield ['Lake Bled', 'Bled', false, true];
        yield ['Tó', 'Kék-tó', false, false];
        yield ['Bled', 'Bohinj', false, false];
        yield ['???', '???', false, false];
    }

    #[DataProvider('names')]
    public function testNamesCompared(string $one, string $other, bool $isSame, bool $isAlike): void
    {
        self::assertSame($isSame, Folded::of($one)->equals(Folded::of($other)));
        self::assertSame($isAlike, Folded::of($one)->resembles(Folded::of($other)));
    }

    public function testAName(): void
    {
        self::assertSame('Silver Falls', SpotName::fromTrusted(' Silver Falls ')->asString());
        self::assertInstanceOf(SpotName::class, SpotName::from(str_repeat('ő', 200)));
        self::assertInstanceOf(InvalidValue::class, SpotName::from(str_repeat('ő', 201)));
        self::assertInstanceOf(InvalidValue::class, SpotName::from(' '));
    }

    public function testANote(): void
    {
        self::assertNull(SpotNote::from(' '));
        self::assertInstanceOf(InvalidValue::class, SpotNote::from(str_repeat('a', 2001)));
        $note = SpotNote::fromTrusted('one');
        self::assertSame("one\ntwo", $note->with(SpotNote::fromTrusted('two'))->asString());
        self::assertSame('one', $note->with($note)->asString());
        self::assertSame('one', $note->with(SpotNote::fromTrusted(str_repeat('a', 1999)))->asString());
    }

    /** @return iterable<array{string, bool}> */
    public static function mapIds(): iterable
    {
        yield ['node/1', true];
        yield ['way/12', true];
        yield ['relation/123', true];
        yield ['house/1', false];
        yield ['node/', false];
        yield ['node', false];
        yield ['node/1/2', false];
        yield ['node/12345678901234567890', false];
    }

    #[DataProvider('mapIds')]
    public function testAnIdInTheMap(string $id, bool $isOne): void
    {
        self::assertSame($isOne, MapId::from($id) instanceof MapId);
    }

    /** @return iterable<array{string, bool}> */
    public static function ids(): iterable
    {
        yield ['0198C2A0-0000-4000-8000-00000000000a', true];
        yield ['0198c2a0-0000-4000-8000-00000000000', false];
        yield ['0198c2a0-0000-4000-8000-00000000000g', false];
        yield ['0198c2a00000400080000000000000000000', false];
        yield ['', false];
    }

    #[DataProvider('ids')]
    public function testAnId(string $id, bool $isOne): void
    {
        self::assertSame($isOne, Uuid::from($id) instanceof Uuid);
    }

    public function testDistances(): void
    {
        $here = Position::fromTrusted(60.0, 179.9);

        self::assertEqualsWithDelta(11_119.5, $here->metersTo(Position::fromTrusted(60.1, 179.9)), 1.0);
        self::assertEqualsWithDelta(11_119.5, $here->metersTo(Position::fromTrusted(60.0, -179.9)), 5.0);
        self::assertSame(0.0, $here->metersTo($here));
        self::assertInstanceOf(InvalidValue::class, Position::from(NAN, 0.0));
    }

    public function testAMistakeInTheStoreIsABug(): void
    {
        $this->expectException(RuntimeException::class);

        WebAddress::fromTrusted('nothing');
    }
}
