<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The map did not answer: worth trying again later. */
final readonly class MapIsSilent implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
