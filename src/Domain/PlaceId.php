<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;
use Tkotosz\NoThrow\NoThrow;

/**
 * The identity of a region or a town: the map's own id of its border (`relation/123`), or the country's code
 * for a country without regions, which is one region itself. A city can be a region and a town in one border:
 * then both have the same id.
 */
final readonly class PlaceId
{
    private const string BORDER = 'relation/';

    #[NoThrow]
    private function __construct(private string $id)
    {
    }

    #[NoThrow]
    public static function from(string $id): self|InvalidValue
    {
        $number = str_starts_with($id, self::BORDER) ? substr($id, strlen(self::BORDER)) : '';
        $isBorder = $number !== '' && strlen($number) < 20 && strspn($number, '0123456789') === strlen($number);

        return $isBorder || CountryCode::from($id) instanceof CountryCode
            ? new self($id)
            : new InvalidValue('id', 'INVALID', 'This is no id of a region or a town.');
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $id): self
    {
        $valid = self::from($id);

        return $valid instanceof self ? $valid : throw new RuntimeException("Stored place id \"$id\" is not one");
    }

    #[NoThrow]
    public static function ofWhole(CountryCode $country): self
    {
        return new self($country->asString());
    }

    #[NoThrow]
    public function asString(): string
    {
        return $this->id;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->id === $other->id;
    }
}
