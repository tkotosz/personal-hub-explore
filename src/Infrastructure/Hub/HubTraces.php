<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\Recording;
use App\Domain\RecordingUnavailable;
use App\Domain\Source;
use App\Domain\SourceUnavailable;
use App\Domain\Trace;
use App\Domain\TraceSource;
use App\Infrastructure\Json;
use DateTimeImmutable;
use Exception;
use Generator;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** The activities and the photos from the platform's services `activities` and `photos`, over their admin subgraphs. */
final readonly class HubTraces implements TraceSource
{
    private const string ACTIVITIES = '{ activityOverview { id sport startedAt endedAt durationSeconds'
        . ' distanceMeters isOffSite } }';
    private const string RECORDING = 'query ($id: ID!) { activity(id: $id) {'
        . ' route track(maxPoints: 60000) { points { time latitude longitude elevationMeters } } } }';
    private const string PHOTOS = 'query ($after: String) { photos(first: 100, after: $after) {'
        . ' nodes { id takenAt position { latitude longitude } } pageInfo { hasNextPage endCursor } } }';
    private const string IMPORTS = '{ photoImports(first: 20) { id finishedAt } }';

    public function __construct(private Subgraph $activities, private Subgraph $photos)
    {
    }

    public function all(Source $source): iterable
    {
        return $source === Source::Activity ? $this->activities() : $this->photos();
    }

    public function photosVersion(): string
    {
        try {
            foreach ($this->photos->ask(self::IMPORTS)->list('photoImports') as $import) {
                if ($import->has('finishedAt')) {
                    return $import->text('id') . ' ' . $import->text('finishedAt');
                }
            }
        } catch (RuntimeException $exception) {
            throw self::unavailable('photos', $exception);
        }

        return '';
    }

    /** @return Generator<int, Trace> */
    private function activities(): Generator
    {
        try {
            foreach ($this->activities->ask(self::ACTIVITIES)->list('activityOverview') as $activity) {
                $at = self::time($activity->text('startedAt'));
                yield new Trace(
                    Source::Activity,
                    $activity->text('id'),
                    $at,
                    $activity->text('sport'),
                    [],
                    $activity->number('durationSeconds') . ' ' . $activity->number('distanceMeters'),
                    // not worked out from the duration, which leaves the pauses out; never before the start
                    $activity->has('endedAt') ? max($at, self::time($activity->text('endedAt'))) : null,
                    $activity->flag('isOffSite'),
                );
            }
        } catch (RuntimeException $exception) {
            throw self::unavailable('activities', $exception);
        }
    }

    /**
     * The route says whether its file was read: null until then, and empty without positions. A recording that is
     * missing then cannot be read at the moment, which is not the same as having none.
     */
    public function linesOf(string $activity): ?array
    {
        try {
            $answer = $this->activities->ask(self::RECORDING, ['id' => $activity]);
            if (!$answer->has('activity') || !$answer->in('activity')->has('route')) {
                return null;
            }
            $found = $answer->in('activity');
            if ($found->texts('route') === []) {
                return [];
            }
            if ($found->has('track')) {
                return Recording::lines(self::points($found->in('track')));
            }
        } catch (RuntimeException $exception) {
            throw self::unavailable('activities', $exception);
        }

        throw new RecordingUnavailable($activity);
    }

    /** @return Generator<int, array{float, float, int, ?float}> those with a position */
    private static function points(Json $track): Generator
    {
        foreach ($track->list('points') as $point) {
            if ($point->has('latitude') && $point->has('longitude')) {
                yield [
                    $point->number('latitude'),
                    $point->number('longitude'),
                    self::time($point->text('time'))->getTimestamp(),
                    $point->has('elevationMeters') ? $point->number('elevationMeters') : null,
                ];
            }
        }
    }

    /** @return Generator<int, Trace> */
    private function photos(): Generator
    {
        try {
            $after = null;
            do {
                $page = $this->photos->ask(self::PHOTOS, ['after' => $after])->in('photos');
                foreach ($page->list('nodes') as $photo) {
                    if ($photo->has('position')) {
                        $position = $photo->in('position');
                        $at = self::time($photo->text('takenAt'));
                        yield new Trace(Source::Photo, $photo->text('id'), $at, null, [[[
                            $position->number('latitude'),
                            $position->number('longitude'),
                            $at->getTimestamp(),
                        ]]]);
                    }
                }
                $more = $page->in('pageInfo');
                $after = $more->isTrue('hasNextPage') ? $more->text('endCursor') : null;
            } while ($after !== null);
        } catch (RuntimeException $exception) {
            throw self::unavailable('photos', $exception);
        }
    }

    private static function time(string $time): DateTimeImmutable
    {
        try {
            return new SafeDateTimeImmutable($time);
        } catch (Exception $exception) {
            throw new RuntimeException("\"$time\" is no time", 0, $exception);
        }
    }

    private static function unavailable(string $service, RuntimeException $exception): SourceUnavailable
    {
        return new SourceUnavailable("The service $service did not answer as expected.", $exception);
    }
}
