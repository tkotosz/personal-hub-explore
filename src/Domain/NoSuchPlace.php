<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No country and no region is known by this. */
final readonly class NoSuchPlace implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
