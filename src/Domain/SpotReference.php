<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A video, a post or a page about a spot. */
final readonly class SpotReference
{
    public function __construct(
        public Uuid $id,
        public WebAddress $address,
        public ?string $title,
        public DateTimeImmutable $addedAt,
    ) {
    }
}
