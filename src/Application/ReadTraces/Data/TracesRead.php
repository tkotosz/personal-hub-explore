<?php

declare(strict_types=1);

namespace App\Application\ReadTraces\Data;

final readonly class TracesRead
{
    public function __construct(
        /** Looked up: new, changed, or the borders are others now. */
        public int $lookedUp = 0,
        /** Gone at the source, or it never counted. */
        public int $forgotten = 0,
        /** Activities whose recording could not be read this time: what is known of them stays. */
        public int $notRead = 0,
        /** Why they could not be read. */
        public ?string $problem = null,
    ) {
    }
}
