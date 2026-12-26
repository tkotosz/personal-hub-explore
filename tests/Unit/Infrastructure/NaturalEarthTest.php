<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\CountryCode;
use App\Infrastructure\NaturalEarth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The countries that come with the service: their capitals lie in them. */
final class NaturalEarthTest extends TestCase
{
    /** @return iterable<string, array{string, string, float, float}> */
    public static function capitals(): iterable
    {
        yield 'Paris' => ['FR', 'France', 48.857, 2.352];
        yield 'Oslo' => ['NO', 'Norway', 59.913, 10.739];
        yield 'Tokyo' => ['JP', 'Japan', 35.690, 139.692];
        yield 'Nairobi' => ['KE', 'Kenya', -1.286, 36.817];
        yield 'Maseru, in a country within another' => ['LS', 'Lesotho', -29.4, 27.7];
    }

    #[DataProvider('capitals')]
    public function testACapitalIsInItsCountryOnly(string $code, string $name, float $latitude, float $longitude): void
    {
        $countries = self::countries();
        $holding = [];
        foreach ($countries->all() as $country) {
            if ($country->outline->holds($latitude, $longitude)) {
                $holding[] = $country->code->asString();
            }
        }

        self::assertSame([$code], $holding);
        self::assertSame($name, $countries->of(CountryCode::fromTrusted($code))?->name);
    }

    public function testThereIsNoOther(): void
    {
        self::assertNull(self::countries()->of(CountryCode::fromTrusted('XX')));
        self::assertGreaterThan(230, count(self::countries()->all()));
    }

    private static function countries(): NaturalEarth
    {
        return new NaturalEarth(__DIR__ . '/../../../data/countries.json');
    }
}
