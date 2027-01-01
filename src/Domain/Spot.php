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
        /** The owner really dreams of it. */
        public bool $isStarred,
        public array $references,
        public DateTimeImmutable $savedAt,
        /** Its line, when it is a way to go: the spot is at its start. */
        public ?Route $route = null,
    ) {
    }

    /** With this line, and at its start. */
    public function withRoute(Route $route, ?CountryCode $country): self
    {
        return clone($this, ['route' => $route, 'position' => $route->start(), 'country' => $country]);
    }

    public function withoutRoute(): self
    {
        return clone($this, ['route' => null]);
    }

    /**
     * With what it did not have yet. What it has stays, its star too: the owner may have written it.
     *
     * @param list<SpotReference> $references
     */
    public function filledWith(
        ?MapId $mapId,
        ?CountryCode $country,
        ?SpotNote $note,
        bool $isStarred,
        array $references,
    ): self {
        $new = array_filter($references, fn (SpotReference $new): bool => !$this->has($new->address));

        return clone($this, [
            'mapId' => $this->mapId ?? $mapId,
            'country' => $this->country ?? $country,
            'note' => $this->note ?? $note,
            'isStarred' => $this->isStarred || $isStarred,
            'references' => [...array_values($new), ...$this->references],
        ]);
    }

    /** With all of another one that is the same place. */
    public function mergedWith(self $other): self
    {
        $merged = $this->filledWith(
            $other->mapId,
            $other->country,
            $other->note,
            $other->isStarred,
            $other->references,
        );
        $references = $merged->references;
        usort($references, static fn (SpotReference $a, SpotReference $b): int => $b->addedAt <=> $a->addedAt);

        // the better line of the two, and the point that belongs to it
        $isOther = $other->route !== null
            && ($this->route === null || (!$this->route->isExact && $other->route->isExact));
        $from = $isOther ? $other : $merged;

        return clone($merged, [
            'route' => $from->route,
            'position' => $from->position,
            'country' => $from->country ?? $merged->country,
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
