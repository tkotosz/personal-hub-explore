<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No spot has this id. */
final readonly class NoSuchSpot implements DomainError
{
    #[NoThrow]
    public function __construct(public string $field)
    {
    }
}
