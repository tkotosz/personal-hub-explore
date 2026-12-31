<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use App\Domain\MapReadings;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `explore_…`, read from the
 * database at each scrape: what was looked up, and what could not be read the last time.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private MapReadings $mapReadings, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP explore_seen Activities and photos that were looked up.',
            '# TYPE explore_seen gauge',
            'explore_seen{source="activity"} ' . $this->count("SELECT COUNT(*) FROM seen WHERE source = 'activity'"),
            'explore_seen{source="photo"} ' . $this->count("SELECT COUNT(*) FROM seen WHERE source = 'photo'"),
            '# HELP explore_countries_waiting Countries whose regions were never read yet.',
            '# TYPE explore_countries_waiting gauge',
            'explore_countries_waiting ' . $this->count('SELECT COUNT(*) FROM region_readings WHERE read_at IS NULL'),
            '# HELP explore_towns Towns that are kept with their borders.',
            '# TYPE explore_towns gauge',
            'explore_towns ' . $this->count('SELECT COUNT(*) FROM towns'),
            '# HELP explore_landmarks Peaks and passes that are on the map.',
            '# TYPE explore_landmarks gauge',
            'explore_landmarks{layer="summits"} '
                . $this->count("SELECT COUNT(*) FROM landmarks WHERE layer = 'summits' AND NOT gone"),
            '# HELP explore_site_places_bytes Size of the places on the map of the site; 0 while they are not shown.',
            '# TYPE explore_site_places_bytes gauge',
            'explore_site_places_bytes ' . $this->count('SELECT SUM(OCTET_LENGTH(places)) FROM site_places'),
            '# HELP explore_readings_failing Sources and countries that could not be read the last time.',
            '# TYPE explore_readings_failing gauge',
            // a country that was taken out of the settings is not read again: it does not count
            'explore_readings_failing ' . ($this->mapReadings->failing() + $this->count(
                'SELECT (SELECT COUNT(*) FROM source_readings WHERE problem IS NOT NULL)'
                . ' + (SELECT COUNT(*) FROM region_readings WHERE failed_at IS NOT NULL)',
            )),
        ]) . "\n";
    }

    /** @param literal-string $sql */
    private function count(string $sql): int
    {
        $count = $this->pdo->query($sql);

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
