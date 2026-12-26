<?php

declare(strict_types=1);

namespace App\Domain;

/** Every country of the world. They come with the service. */
interface Countries
{
    /** @return list<Country> by name */
    public function all(): array;

    public function of(CountryCode $code): ?Country;
}
