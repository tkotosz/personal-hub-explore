<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use App\Application\ReadRegions\Data\ReadDueRegions;
use App\Application\ReadRegions\ReadRegions;
use App\Application\ReadTraces\Data\ReadDueTraces;
use App\Application\ReadTraces\ReadTraces;
use App\Domain\Source;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The worker's schedule, looked at once a minute: the regions of one country read when one is due, then the
 * activities and the photos when they are due. A source that gives nothing is no failure: it is logged as a
 * warning and asked again. What is logged says how many, never which place.
 */
final class Schedule
{
    private const int LOOK_EVERY_SECONDS = 60;

    private ?int $lastLook = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * After a look that broke the next one follows at once, so that a broken connection fails enough rounds in
     * a row for the worker to start again (`FailedRounds`).
     */
    public function look(): void
    {
        $now = $this->clock->now()->getTimestamp();
        if ($this->lastLook !== null && $now - $this->lastLook < self::LOOK_EVERY_SECONDS) {
            return;
        }
        $this->readRegions();
        $this->readTraces(Source::Activity);
        $this->readTraces(Source::Photo);
        $this->lastLook = $now;
    }

    private function readRegions(): void
    {
        $read = $this->pipelines->run(ReadRegions::class, new ReadDueRegions());
        if ($read instanceof BrokenPipe) {
            throw $read->exception;
        }
        if ($read->problem !== null) {
            $this->logger->warning('Regions of a country not read', ['problem' => $read->problem]);
        } elseif ($read->country !== null) {
            $this->logger->info('Regions of a country read', ['regions' => $read->regions]);
        }
    }

    private function readTraces(Source $source): void
    {
        $read = $this->pipelines->run(ReadTraces::class, new ReadDueTraces($source));
        if ($read instanceof BrokenPipe) {
            throw $read->exception;
        }
        if ($read->problem !== null) {
            $this->logger->warning('A source not read', ['source' => $source->value, 'problem' => $read->problem]);
        } elseif ($read->lookedUp + $read->forgotten > 0) {
            $this->logger->info('A source read', [
                'source' => $source->value,
                'lookedUp' => $read->lookedUp,
                'forgotten' => $read->forgotten,
            ]);
        }
    }
}
