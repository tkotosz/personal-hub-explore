<?php

declare(strict_types=1);

namespace App\Domain;

/** What the owner said about a place by hand: they were there, or they were not. It always wins. */
final readonly class Mark
{
    private function __construct(
        public Place $place,
        public bool $been,
        /** When they were there, if they said it. */
        public ?Year $year,
    ) {
    }

    public static function been(Place $place, ?Year $year): self
    {
        return new self($place, true, $year);
    }

    public static function notBeen(Place $place): self
    {
        return new self($place, false, null);
    }

    /** They cannot both be true: someone who was in a town was in its region, and in its country. */
    public function contradicts(self $other): bool
    {
        [$been, $notBeen] = $this->been ? [$this, $other] : [$other, $this];

        return $this->been !== $other->been && $notBeen->place->holds($been->place);
    }
}
