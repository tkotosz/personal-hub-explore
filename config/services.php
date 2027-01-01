<?php

declare(strict_types=1);

use App\Domain\Countries;
use App\Domain\IgnoredPhotos;
use App\Domain\MapRoutes;
use App\Domain\MapSearch;
use App\Domain\Marks;
use App\Domain\Peaks;
use App\Domain\PeakSource;
use App\Domain\PickedCountries;
use App\Domain\Regions;
use App\Domain\RegionSource;
use App\Domain\SiteMap;
use App\Domain\SourceReadings;
use App\Domain\Spots;
use App\Domain\Towns;
use App\Domain\TownSource;
use App\Domain\TraceSource;
use App\Domain\TrackFiles;
use App\Domain\Visits;
use App\Infrastructure\Gpx\GpxOnTheWeb;
use App\Infrastructure\Hub\HubTraces;
use App\Infrastructure\Hub\Subgraph;
use App\Infrastructure\NaturalEarth;
use App\Infrastructure\OpenStreetMap\Nominatim;
use App\Infrastructure\OpenStreetMap\Overpass;
use App\Infrastructure\OpenStreetMap\OverpassPeaks;
use App\Infrastructure\OpenStreetMap\OverpassRegions;
use App\Infrastructure\OpenStreetMap\OverpassRoutes;
use App\Infrastructure\OpenStreetMap\OverpassTowns;
use App\Infrastructure\OpenStreetMap\Pace;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresIgnoredPhotos;
use App\Infrastructure\Postgres\PostgresMarks;
use App\Infrastructure\Postgres\PostgresPeaks;
use App\Infrastructure\Postgres\PostgresRegions;
use App\Infrastructure\Postgres\PostgresSiteMap;
use App\Infrastructure\Postgres\PostgresSourceReadings;
use App\Infrastructure\Postgres\PostgresSpots;
use App\Infrastructure\Postgres\PostgresTowns;
use App\Infrastructure\Postgres\PostgresVisits;
use App\Infrastructure\SystemClock;
use App\Presentation\Cli\Cli;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Inbox;
use App\Presentation\Http\Api;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpUrl;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (README, "The image").

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (README, \"The image\")");

// a setting with a value of its own when it is not set, or empty
$setting = static fn (Container $c, string $name, string $otherwise): string
    => $c->get(Environment::class)->variable($name) ?: $otherwise;

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database: the regions, towns and peaks, what was looked up, the owner's marks, the spots to
    // visit, and the copy of the places for the owner's site
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),
    Regions::class => PostgresRegions::class,
    Towns::class => PostgresTowns::class,
    Peaks::class => PostgresPeaks::class,
    Visits::class => PostgresVisits::class,
    Marks::class => PostgresMarks::class,
    IgnoredPhotos::class => PostgresIgnoredPhotos::class,
    SourceReadings::class => PostgresSourceReadings::class,
    Spots::class => PostgresSpots::class,
    SiteMap::class => PostgresSiteMap::class,

    // the message broker: only the worker and the migrations use it
    Inbox::class => static fn (Container $c): Inbox => new Inbox(
        static fn (): AMQPChannel => AmqpUrl::channel($required($c, 'MESSAGE_BROKER_URL')),
        $c->get(HandleEvent::class),
    ),

    // the borders: the countries' come with the service, the regions' and the towns' from OpenStreetMap, the peaks too
    Countries::class => static fn (): Countries => new NaturalEarth(dirname(__DIR__) . '/data/countries.json'),
    RegionSource::class => OverpassRegions::class,
    TownSource::class => OverpassTowns::class,
    PeakSource::class => OverpassPeaks::class,
    PickedCountries::class => static fn (Container $c): PickedCountries => PickedCountries::fromSettings(
        $setting($c, 'TOWN_COUNTRIES', ''),
        $setting($c, 'PEAK_COUNTRIES', ''),
    ),
    Overpass::class => static fn (Container $c): Overpass => new Overpass(
        HttpClient::create(),
        $setting($c, 'OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
    ),

    // a place looked up by its name in OpenStreetMap: one search a second, as its policy asks
    MapSearch::class => static fn (Container $c): MapSearch => new Nominatim(
        HttpClient::create(),
        $setting($c, 'NOMINATIM_URL', 'https://nominatim.openstreetmap.org/search'),
        new Pace(sys_get_temp_dir() . '/nominatim-last-search', 1.0),
    ),

    // marked routes in OpenStreetMap, and GPX files from addresses the owner or an agent gives: those only from the
    // public web, never from inside the network this runs in
    MapRoutes::class => static fn (Container $c): MapRoutes => new OverpassRoutes(
        HttpClient::create(),
        $setting($c, 'OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
    ),
    TrackFiles::class => static fn (): TrackFiles => new GpxOnTheWeb(
        new NoPrivateNetworkHttpClient(HttpClient::create()),
    ),

    // the activities and the photos: the platform's own services, asked with this service's token
    TraceSource::class => static fn (Container $c): TraceSource => new HubTraces(
        new Subgraph(
            HttpClient::create(),
            $setting($c, 'ACTIVITIES_URL', 'http://activities:8080/graphql/admin'),
            $required($c, 'SERVICE_TOKEN'),
        ),
        new Subgraph(
            HttpClient::create(),
            $setting($c, 'PHOTOS_URL', 'http://photos:8080/graphql/admin'),
            $required($c, 'SERVICE_TOKEN'),
        ),
    ),
    ClockInterface::class => SystemClock::class,

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'explore',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'explore'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values (they may hold personal data), at most 200 a pipeline, the oldest removed
    // first, in var/traces (a volume where it runs). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (the OTEL_* settings): a run's span
    // is a child of the span current when it starts (the request's, an event's consumer span)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
