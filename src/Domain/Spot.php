<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A place the owner wants to visit, with what made them want to. */
final readonly class Spot
{
    /** @param list<SpotReference> $references the latest first, each address once */
    public function __construct(
        public Uuid $id,
        public SpotName $name,
        public SpotKind $kind,
        public Position $position,
        public ?MapId $mapId,
        public ?CountryCode $country,
        public ?SpotNote $note,
        /** The owner was there: no longer to visit, but kept. */
        public bool $been,
        public array $references,
        public DateTimeImmutable $savedAt,
    ) {
    }

    /**
     * With what it did not have yet. What it has stays: the owner may have written it.
     *
     * @param list<SpotReference> $references
     */
    public function filledWith(?MapId $mapId, ?CountryCode $country, ?SpotNote $note, array $references): self
    {
        $new = array_filter($references, fn (SpotReference $new): bool => !$this->has($new->address));

        return clone($this, [
            'mapId' => $this->mapId ?? $mapId,
            'country' => $this->country ?? $country,
            'note' => $this->note ?? $note,
            'references' => [...array_values($new), ...$this->references],
        ]);
    }

    /** With all of another one that is the same place. */
    public function mergedWith(self $other): self
    {
        $merged = $this->filledWith($other->mapId, $other->country, $other->note, $other->references);
        $references = $merged->references;
        usort($references, static fn (SpotReference $a, SpotReference $b): int => $b->addedAt <=> $a->addedAt);

        return clone($merged, [
            'note' => $this->note === null || $other->note === null ? $merged->note : $this->note->with($other->note),
            'been' => $this->been || $other->been,
            'references' => $references,
        ]);
    }

    /** @param list<Uuid> $ids */
    public function withoutReferences(array $ids): self
    {
        return clone($this, ['references' => array_values(array_filter(
            $this->references,
            static fn (SpotReference $kept): bool => !array_any($ids, $kept->id->equals(...)),
        ))]);
    }

    private function has(WebAddress $address): bool
    {
        return array_any(
            $this->references,
            static fn (SpotReference $kept): bool => $kept->address->equals($address),
        );
    }
}
