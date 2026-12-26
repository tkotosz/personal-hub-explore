<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;
use Tkotosz\NoThrow\NoThrow;

/** A country's code in ISO 3166-1, such as FR (XK for Kosovo). */
final readonly class CountryCode
{
    #[NoThrow]
    private function __construct(private string $code)
    {
    }

    #[NoThrow]
    public static function from(string $code): self|InvalidValue
    {
        return strlen($code) === 2 && strspn($code, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ') === 2
            ? new self($code)
            : new InvalidValue('code', 'INVALID', 'A country has a code of two capital letters.');
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $code): self
    {
        $valid = self::from($code);

        return $valid instanceof self ? $valid : throw new RuntimeException("Stored country code \"$code\" is not one");
    }

    #[NoThrow]
    public function asString(): string
    {
        return $this->code;
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
