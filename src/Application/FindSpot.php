<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\NoSuchSpot;
use App\Domain\Spot;
use App\Domain\Spots;
use App\Domain\Uuid;

/** The spot an id is of. */
final readonly class FindSpot
{
    public function __construct(private Spots $spots)
    {
    }

    /** @param string $field where the id stands in what was asked */
    public function by(string $id, string $field = 'id'): Spot|NoSuchSpot
    {
        $id = Uuid::from($id);

        return ($id instanceof Uuid ? $this->spots->of($id) : null) ?? new NoSuchSpot($field);
    }
}
