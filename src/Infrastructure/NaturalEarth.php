<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Countries;
use App\Domain\Country;
use App\Domain\CountryCode;
use App\Domain\Outline;
use ReflectionClass;
use RuntimeException;
use Safe\Exceptions\FilesystemException;
use Safe\Exceptions\JsonException;

use function Safe\file_get_contents;
use function Safe\json_decode;

/** The countries of Natural Earth (public domain), from the file that comes with the service (bin/make-countries). */
final class NaturalEarth implements Countries
{
    /** @var ?array<string, Country> by code, in the order of the names */
    private ?array $countries = null;

    public function __construct(private readonly string $file)
    {
    }

    public function all(): array
    {
        return array_values($this->read());
    }

    public function of(CountryCode $code): ?Country
    {
        return $this->read()[$code->asString()] ?? null;
    }

    /** @return array<string, Country> */
    private function read(): array
    {
        if ($this->countries !== null) {
            return $this->countries;
        }
        try {
            $file = Json::object(json_decode(file_get_contents($this->file), true));
        } catch (FilesystemException | JsonException $exception) {
            throw new RuntimeException('The countries could not be read', 0, $exception);
        }
        $countries = [];
        foreach ($file->list('countries') as $country) {
            $code = $country->text('code');
            $rings = $country->texts('rings');
            $countries[$code] = new Country(
                CountryCode::fromTrusted($code),
                $country->text('name'),
                // read when it is first used: most requests need the borders of a few countries at most
                new ReflectionClass(Outline::class)->newLazyProxy(
                    static fn (): Outline => Outline::fromTrusted($rings),
                ),
            );
        }

        return $this->countries = $countries;
    }
}
