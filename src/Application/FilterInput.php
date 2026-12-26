<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Filter;
use App\Domain\InvalidValue;
use App\Domain\Source;

/** A filter as it was asked for, not checked yet. */
final readonly class FilterInput
{
    /** @param list<string> $sports */
    public function __construct(
        public ?Source $source = null,
        public array $sports = [],
        public ?string $from = null,
        public ?string $to = null,
    ) {
    }

    public function filter(): Filter|InvalidValue
    {
        return Filter::from($this->source, $this->sports, $this->from, $this->to);
    }
}
