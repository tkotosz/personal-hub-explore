<?php

declare(strict_types=1);

namespace App\Infrastructure\Hub;

use App\Domain\EncodedLine;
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
    private const string ACTIVITIES = '{ activityOverview { id sport startedAt route } }';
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
                yield new Trace(
                    Source::Activity,
                    $activity->text('id'),
                    self::time($activity->text('startedAt')),
                    $activity->text('sport'),
                    // no route: its file was not read yet, or it has no positions
                    $activity->has('route')
                        ? array_merge(...array_map(EncodedLine::read(...), $activity->texts('route')))
                        : [],
                );
            }
        } catch (RuntimeException $exception) {
            throw self::unavailable('activities', $exception);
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
                        yield new Trace(
                            Source::Photo,
                            $photo->text('id'),
                            self::time($photo->text('takenAt')),
                            null,
                            [[$position->number('latitude'), $position->number('longitude')]],
                        );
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
