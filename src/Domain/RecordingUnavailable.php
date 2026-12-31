<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** One activity's recording could not be read, though it has one: the others can still be, and it is asked again later. */
final class RecordingUnavailable extends RuntimeException
{
    public function __construct(string $activity)
    {
        parent::__construct("The recording of the activity $activity could not be read.");
    }
}
