<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use RuntimeException;
use Safe\Exceptions\SafeExceptionInterface;

use function Safe\fclose;
use function Safe\flock;
use function Safe\fopen;
use function Safe\ftruncate;
use function Safe\fwrite;
use function Safe\rewind;
use function Safe\stream_get_contents;

/** Lets one caller through at a time, never sooner than some seconds after the one before. */
final readonly class Pace
{
    /** @param string $file where the time of the last one is kept, for every process of the container */
    public function __construct(private string $file, private float $seconds)
    {
    }

    public function wait(): void
    {
        try {
            $file = fopen($this->file, 'c+');
            flock($file, LOCK_EX);
            $wait = (float) stream_get_contents($file) + $this->seconds - microtime(true);
            if ($wait > 0) {
                usleep((int) (min($wait, $this->seconds) * 1_000_000));
            }
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, sprintf('%.6F', microtime(true)));
            fclose($file);
        } catch (SafeExceptionInterface $exception) {
            throw new RuntimeException("The file $this->file could not be used", 0, $exception);
        }
    }
}
