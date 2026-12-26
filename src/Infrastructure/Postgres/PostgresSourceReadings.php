<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Source;
use App\Domain\SourceReading;
use App\Domain\SourceReadings;

/** How far each source is read, in the table `source_readings`. */
final readonly class PostgresSourceReadings implements SourceReadings
{
    public function __construct(private Database $database)
    {
    }

    public function of(Source $source): SourceReading
    {
        $rows = $this->database->rows(
            'SELECT ' . Times::column('read_at') . ', ' . Times::column('asked_at')
            . ', borders, version, problem FROM source_readings WHERE source = :source',
            ['source' => $source->value],
        );

        return $rows === [] ? new SourceReading($source) : new SourceReading(
            $source,
            Times::read($rows[0]->textOrNull('read_at')),
            Times::read($rows[0]->textOrNull('asked_at')),
            $rows[0]->text('borders'),
            $rows[0]->text('version'),
            $rows[0]->textOrNull('problem'),
        );
    }

    public function keep(SourceReading $reading): void
    {
        $this->database->change([[
            'INSERT INTO source_readings (source, read_at, asked_at, borders, version, problem)'
            . ' VALUES (:source, CAST(:read AS timestamptz), CAST(:asked AS timestamptz), :borders, :version, :problem)'
            . ' ON CONFLICT (source) DO UPDATE SET read_at = EXCLUDED.read_at, asked_at = EXCLUDED.asked_at,'
            . ' borders = EXCLUDED.borders, version = EXCLUDED.version, problem = EXCLUDED.problem',
            [
                'source' => $reading->source->value,
                'read' => Times::write($reading->readAt),
                'asked' => Times::write($reading->askedAt),
                'borders' => $reading->borders,
                'version' => $reading->version,
                'problem' => $reading->problem,
            ],
        ]]);
    }
}
