<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\PlaceId;
use RuntimeException;
use Safe\Exceptions\JsonException;

use function Safe\json_decode;

/** A row of the database, its columns read as what they are. */
final readonly class Row
{
    /** @param array<array-key, mixed> $columns */
    public function __construct(private array $columns)
    {
    }

    public function text(string $column): string
    {
        return $this->textOrNull($column) ?? throw new RuntimeException("The column $column has no text");
    }

    public function textOrNull(string $column): ?string
    {
        $value = $this->columns[$column] ?? null;

        return is_string($value) ? $value : null;
    }

    public function number(string $column): int
    {
        return $this->numberOrNull($column) ?? throw new RuntimeException("The column $column has no number");
    }

    public function numberOrNull(string $column): ?int
    {
        $value = $this->columns[$column] ?? null;

        return is_int($value) || is_numeric($value) ? (int) $value : null;
    }

    public function decimal(string $column): float
    {
        return $this->decimalOrNull($column) ?? throw new RuntimeException("The column $column has no number");
    }

    public function decimalOrNull(string $column): ?float
    {
        $value = $this->columns[$column] ?? null;

        return is_float($value) || is_numeric($value) ? (float) $value : null;
    }

    public function placeOrNull(string $column): ?PlaceId
    {
        $id = $this->textOrNull($column);

        return $id === null ? null : PlaceId::fromTrusted($id);
    }

    public function isTrue(string $column): bool
    {
        return ($this->columns[$column] ?? null) === true;
    }

    /** @return list<string> from a JSON array */
    public function texts(string $column): array
    {
        try {
            $values = json_decode($this->text($column), true);
        } catch (JsonException $exception) {
            throw new RuntimeException("The column $column has no list", 0, $exception);
        }

        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }
}
