<?php

declare(strict_types=1);

namespace App\Domain;

/** What the owner said by hand. */
interface Marks
{
    /** @return list<Mark> */
    public function all(): array;

    /** In place of an earlier one about the same place. The marks it contradicts go: the last word counts. */
    public function put(Mark $mark): void;

    public function remove(CountryCode $country, ?RegionId $region): void;
}
