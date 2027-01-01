<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use App\Application\ReadPeaks\Data\ReadDuePeaks;
use App\Application\ReadPeaks\ReadPeaks;
use App\Application\ReadRegions\Data\ReadDueRegions;
use App\Application\ReadRegions\ReadRegions;
use App\Application\ReadTowns\Data\ReadDueTowns;
use App\Application\ReadTowns\ReadTowns;
use App\Application\ReadTraces\Data\ReadDueTraces;
use App\Application\ReadTraces\ReadTraces;
use App\Application\RenewSitePlaces\Data\RenewDueSitePlaces;
use App\Application\RenewSitePlaces\RenewSitePlaces;
use App\Domain\Source;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The worker's schedule, looked at once a minute: the regions of one country read when one is due, or else the
 * towns or the peaks of one, then the activities and the photos when they are due, then the places on the owner's site
 * made anew when they are (also while the activities or the photos are read, which can take long). A source that gives
 * nothing is no failure: it is logged as a warning and asked again. What is logged says how many, never which place.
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
        // once a look is enough for a public server
        $this->readRegions() || $this->readTowns() || $this->readPeaks();
        $this->readTraces(Source::Activity);
        $this->readTraces(Source::Photo);
        $this->renewSitePlaces();
        $this->lastLook = $now;
    }

    /** @return bool whether the map was asked */
    private function readRegions(): bool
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

        return $read->country !== null;
    }

    /** @return bool whether the map was asked */
    private function readTowns(): bool
    {
        $read = $this->pipelines->run(ReadTowns::class, new ReadDueTowns());
        if ($read instanceof BrokenPipe) {
            throw $read->exception;
        }
        if ($read->problem !== null) {
            $this->logger->warning('Towns of a country not read', ['problem' => $read->problem]);
        } elseif ($read->country !== null) {
            $this->logger->info('Towns of a country read', ['towns' => $read->towns]);
        }

        return $read->country !== null;
    }

    /** @return bool whether the map was asked */
    private function readPeaks(): bool
    {
        $read = $this->pipelines->run(ReadPeaks::class, new ReadDuePeaks());
        if ($read instanceof BrokenPipe) {
            throw $read->exception;
        }
        if ($read->problem !== null) {
            $this->logger->warning('Peaks of a country not read', ['problem' => $read->problem]);
        } elseif ($read->country !== null) {
            $this->logger->info('Peaks of a country read', ['peaks' => $read->peaks]);
        }

        return $read->country !== null;
    }

    private function readTraces(Source $source): void
    {
        $read = $this->pipelines->run(ReadTraces::class, new ReadDueTraces($source));
        if ($read instanceof BrokenPipe) {
            throw $read->exception;
        }
        if ($read->problem !== null) {
            $this->logger->warning('A source not read', ['source' => $source->value, 'problem' => $read->problem]);
        }
        if ($read->notRead > 0) {
            $this->logger->warning('Recordings not read', ['recordings' => $read->notRead]);
        }
        if ($read->lookedUp + $read->forgotten > 0) {
            $this->logger->info('A source read', [
                'source' => $source->value,
                'lookedUp' => $read->lookedUp,
                'forgotten' => $read->forgotten,
            ]);
        }
    }

    private function renewSitePlaces(): void
    {
        $renewed = $this->pipelines->run(RenewSitePlaces::class, new RenewDueSitePlaces());
        if ($renewed instanceof BrokenPipe) {
            throw $renewed->exception;
        }
        if ($renewed->places !== null) {
            $this->logger->info('Places on the site made anew', [
                'countries' => count($renewed->places->countries),
                'regions' => count($renewed->places->regions),
                'towns' => count($renewed->places->towns),
                'summits' => count($renewed->places->summits),
            ]);
        }
    }
}
