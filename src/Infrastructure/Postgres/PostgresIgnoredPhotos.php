<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\IgnoredPhotos;
use App\Domain\Peak;

/** The layer `summits` of the table `landmarks_without_photos`. */
final readonly class PostgresIgnoredPhotos implements IgnoredPhotos
{
    public function __construct(private Database $database)
    {
    }

    public function summits(): array
    {
        return array_map(PostgresPeaks::peak(...), $this->database->rows(
            'SELECT ' . PostgresPeaks::COLUMNS . ' FROM landmarks_without_photos i'
            . ' JOIN landmarks l ON l.layer = i.layer AND l.id = i.landmark'
            . " WHERE i.layer = 'summits' ORDER BY l.id",
        ));
    }

    public function ignoreOn(Peak $summit): void
    {
        $this->database->change([[
            "INSERT INTO landmarks_without_photos (layer, landmark) VALUES ('summits', :id) ON CONFLICT DO NOTHING",
            ['id' => $summit->id->asString()],
        ]]);
    }

    public function countOn(Peak $summit): void
    {
        $this->database->change([[
            "DELETE FROM landmarks_without_photos WHERE layer = 'summits' AND landmark = :id",
            ['id' => $summit->id->asString()],
        ]]);
    }
}
