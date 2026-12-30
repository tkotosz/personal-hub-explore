<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What something is in OpenStreetMap: `node/123`, `way/123` or `relation/123`. */
final readonly class MapId
{
    private const array TYPES = ['node', 'way', 'relation'];

    private function __construct(private string $id)
    {
    }

    public static function from(string $id): self|InvalidValue
    {
        [$type, $number] = [...explode('/', $id, 2), ''];
        $isNumber = $number !== '' && strlen($number) < 20 && strspn($number, '0123456789') === strlen($number);

        return $isNumber && in_array($type, self::TYPES, true)
            ? new self($id)
            : new InvalidValue('mapId', 'INVALID', 'An id in the map is such as node/123, way/123 or relation/123.');
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $id): self
    {
        $valid = self::from($id);

        return $valid instanceof self ? $valid : throw new RuntimeException("Stored map id \"$id\" is not one");
    }

    public function asString(): string
    {
        return $this->id;
    }

    /** Routes are relations, and so are areas made of several lines. */
    public function isRelation(): bool
    {
        return str_starts_with($this->id, 'relation/');
    }

    public function equals(self $other): bool
    {
        return $this->id === $other->id;
    }
}
