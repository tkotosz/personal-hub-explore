# explore: a personal-hub service built with Turnout

See `README.md` for how it is laid out, run and checked. It meets personal-hub's service contract
(its `docs/architecture.md`, section 7, and `contract/`); `make contract-verify` in
personal-hub checks it. Everything runs in containers (`make test`, `make lint`), and needs only
Docker. The image has the PHP extensions the service needs (amqp, pdo_pgsql, opentelemetry).

**This repository builds a Docker image and knows nothing of where or how it runs.** What the image accepts is
in the README ("The image"): keep it in step with the code. Which version runs, with which settings,
containers, labels and volumes, is decided in personal-hub (`services/explore.yaml`), and so is running this
checkout on the local hub (there: `make dev service=explore`).

**A release** is a GitHub release `vX.Y.Z` on `main` (`gh release create v1.2.3 --generate-notes`): it runs the
checks and publishes `tkotosz/personal-hub-explore:X.Y.Z`, once; the tag is the only version. Its notes say
when a release needs a new setting, container or event label, which then changes in personal-hub with the version.

- Hub conventions as plain code: `src/Presentation/Http/GraphQL/` (the two subgraphs, resolvers
  running use cases; expected problems as `userErrors`, a `BrokenPipe` as a GraphQL error),
  `src/Presentation/Http/Operations/` (health, metrics), `src/Presentation/Cli/` (`db:migrate`, the worker),
  `config/services.php` (database, clock, logger, the runs kept, the spans).
- Runs: the runs where a step threw are kept in `var/traces/` (`Traces`: no values, 200 a
  pipeline), a named volume in production (README "Failed runs"); every run and stage is a span
  (`Spans`, the container's `Observer`), nested in the request's span; the kernel's log line for a
  step that threw carries `runId` beside `traceId`. Use cases run from resolvers through
  `Pipelines::run()`, so they are kept, logged and traced as requests are. The tests keep no runs
  (`TestContainer`: `Traces => null`). A volume a container writes to, besides
  `explore-cache`, is listed in `personal-hub.writable-volumes` there (the
  traces' volume is).
- The worker (`src/Presentation/Cli/Worker/`) only looks once a minute whether something is due.
  When it is due is the domain's (`RegionReading`, `MapReading` for towns and peaks, `SourceReading`, their `isDueAt()`), so a restart
  reads nothing twice. So is when the places on the owner's site are made anew (`SiteState`).
- Events: the service consumes two (`src/Presentation/Events/`: `Subscriptions` lists them, `HandleEvent` runs the use case)
  and publishes none: no outbox. The worker takes them after its look, and connects to the broker only then (`Inbox`), so it
  reads without one too: what an event says is also found by the reading. They are not deduplicated (no table for it): a
  use case an event runs has to stand being run twice, and late. An event type to add is a label in personal-hub too.
- Where something was is decided in three places: `PlaceFinder` for countries and regions, `TownFinder` for towns,
  `SummitFinder` for peaks and passes (README "Borders and summits"). There are too many towns and peaks to hold them
  all, so they are read a square of the map at a time: never load every border of a country to answer something. A border is made simpler line by line,
  before the lines are joined, so neighbors still meet without a gap.
- Positions and routes of activities and photos are never kept, and none is logged, a spot's neither. A log line says
  how many, never which place.
- A source that does not give everything gives nothing: `SourceUnavailable`. Nothing is forgotten
  after a failure.
- OpenStreetMap is reached only through `RegionSource`, `TownSource`, `PeakSource`, `MapSearch` and `MapRoutes`, the
  platform's services only through `TraceSource`. An address somebody gives is asked only through `TrackFiles`, whose client refuses what is
  inside the network (`config/services.php`): never ask one with a plain client.
- Another country's regions are one line in `RegionLevels`: check the number of its regions
  against the official one, and that they leave no gap between them.
- A peak is never deleted, only flagged as gone: visits refer to it. Another kind of place that is one point is another
  layer of the `landmarks` tables, not new tables.
- A **spot** (a place to visit) has nothing to do with `Place` and visits: never call `Regions::want()` for one, as new
  borders have every activity and photo read again. It is an entity (`SpotFields::references()`): other services keep its id.
  A use case that changes one reads and keeps it within `Spots::oneAtATime()`, after it asked others for what it needs.
- **The public subgraph reads the table `site_places` and nothing else,** through `SiteMap`. What is in it is made by
  `PlacesForSite` for everybody to read: a field added to `SitePlaces`, `SiteArea` or `SiteSummit` is a decision of the
  owner, and never an id, a day, a time or a count of photos (README "On the owner's site"). A use case that changes what
  the owner said about a place, or anything else in `SiteLayer::basis()`, calls `SiteLayer::renew()`. What may have to leave
  the site without the owner's word is in `Visits::siteVersion()`.
  The places are made only inside `SiteMap::oneAtATime()`, and what the owner said is read in there too.
- **The tables of region and town levels cover all of Europe on purpose,** the countries whose towns and
  peaks are read are settings (`TOWN_COUNTRIES`, `PEAK_COUNTRIES`) that are written in no repository, and tests, examples, commit messages and
  pull requests use the invented world: this repository is public, and must not say where the owner has been.
- Layers: `src/Domain/` (the model, the interfaces of what it needs), `src/Application/<UseCase>/`
  (a use case: a command in, a domain result or domain errors out; `Data/`, `Component/`,
  `Error/`, and `ReadModel/` for one that only reads), `src/Infrastructure/` (adapters of the
  domain's interfaces and of the read models, listed in the adapters' phpat rule), and the ways in,
  `src/Presentation/Http/`, `src/Presentation/Cli/` and `src/Presentation/Events/`. Dependencies point inward, checked by
  PHPStan (`tests/Architecture/Layers.php`, phpat): what the inner layers may use is listed;
  a package or PHP class a layer needs is added there, on purpose.
- The application over HTTP is one pipeline (`src/Presentation/Http/Api.php`): endpoints named in
  `Pipeline::choose(...)` by class, listed by hand, then what is left answered. Nothing is found
  by scanning: an endpoint answers requests only once `Api` names it. Console commands are listed
  by hand in `src/Presentation/Cli/Cli.php`.
- An endpoint, a use case, a command, and a flow several share, is a class making its pipeline:
  the flow returned by `__invoke()`, its `@return` naming the errors it can give, its steps named
  by class (`->pipe(CountThem::class)`). The kernel has the container make every class named; a
  class's dependencies go in its own constructor, never passed along.
- A console command is marked `#[Command('group:name', …)]`: from its input class (constructor
  parameters marked `#[Argument]` / `#[Option]`) to an `Outcome`, every error answered
  (`SomethingBroke` last).
- Steps are small classes with typed `__invoke()`. A domain error is a value returned, never an
  exception thrown.
- A value with a rule is a value object (`CountryCode`: a private constructor, `from()` giving the
  value or a domain error, `asString()`, `equals()`); what holds one holds a valid one. Every
  dependency is required: no optional constructor argument with a default object.
- PHP's functions that fail by returning `false` are called as their `Safe\` versions
  (`use function Safe\fopen;`); PHPStan reports one that isn't. An adapter catches Safe's
  exceptions and throws what its interface promises. Where `false` is an answer, PHP's own
  function stays, the rule silenced on that line with the reason.
- The container builds classes from their constructors. `config/services.php` defines only what
  it can't build: an interface's class, a class built from settings.
- Tests, five kinds, one example of each to copy (README "Testing"):
  - business rules only as scenarios in `features/` (Behat, the `application` suite: the use
    cases on the application's container with the in-memory adapters, `tests/TestContainer.php`),
    in the business's words; one feature and one context per use case (`tests/Application/`),
    shared contexts for steps more than one feature uses, the last use case's result in
    `LastResult`, every context listed in `behat.php`; no base contexts; contexts take services as
    typed step or constructor parameters (Behat autowires them; no container lookups in steps),
    check with `webmozart/assert`;
  - unit tests (`tests/Unit/`) for a component's edges;
  - a port test for each endpoint and command (`tests/Ports/`): the translation only, the use
    case replaced by a stand-in (`StandIn::giving(...)`, `Pipelines::with([UseCase::class => ...])`):
    the command it received, and each result and error answered;
  - a contract test for each interface the application tests fake (`tests/Contract/`): the same
    cases for the in-memory and the real adapter, through a data provider;
  - end to end (`tests/EndToEnd/`): a few, through the booted kernel.
  A behavior is tested at one level only. The conventions are tested too
  (`tests/Architecture/ConventionsTest.php`, PHPUnit): every context is listed in `behat.php`,
  every endpoint is named in `Api` and every command in `Cli`; a failure names the line to write.
  A service that drops a convention deletes its test.
- `composer.lock` is committed. CI (`.github/workflows/ci.yml`) installs from it and audits it
  (`composer audit --locked`), weekly too. Composer runs on the host (it needs git for the VCS
  repositories): `composer require … --ignore-platform-req=ext-amqp
  --ignore-platform-req=ext-intl --ignore-platform-req=ext-opentelemetry --ignore-platform-req=ext-pdo_pgsql`.
- Check every change with `make test` (Behat, PHPUnit) and `make lint` (PHPStan level max,
  strict rules, the layers; PHPCS: PSR-12, and classes imported with `use`, root-namespace ones
  too: `use RuntimeException;`, never `\RuntimeException`; `vendor/bin/phpcbf` fixes what it
  reports, long lines are wrapped by hand).

## Finding your way

Read the service's shape and its runs as text before opening files (`vendor/bin/turnout`, on the
host after `composer install`, or in the dev container: `docker compose -f compose.test.yaml run --rm explore-lint
vendor/bin/turnout …`; on the host, PHP warns that the opentelemetry
extension is missing: harmless here):

- `vendor/bin/turnout map`: every route and console command, one block each: its stages with
  their file and line, the errors each stage gives, what answers them, and `⚡` on a stage that may
  throw. `turnout map <text>` shows only the routes and commands whose name, path or class holds
  the text; `--no-files` leaves the files out. A GraphQL endpoint is one route: the use cases its
  resolvers run are in `AdminSubgraph.php` and `PublicSubgraph.php` (`src/Presentation/Http/GraphQL/`).
- `vendor/bin/turnout runs`: the runs kept in `var/traces/`, newest first, one line each: when,
  the label, the outcome (a value, which error, or broken) and the stage that broke. `--failed`
  shows the failed runs only.
- `vendor/bin/turnout run <id>`: one run, stage by stage, nested stages indented, each with its
  rail and its time, and where a stage threw, the exception with its file and line. Production
  keeps no values.
- `runs` and `run` take `--traces <folder>` for runs copied from elsewhere: production's, copied
  by personal-hub's `bin/run-fetch` (README "Failed runs"). A log line's `runId` names the run.
- `vendor/bin/turnout view`: the same on boards, in the browser, for a person to look at.

## Pitfalls

Each with what to do instead. Add one when you find it; one fixed in Turnout or the SDK leaves the
list.

- Behat: one step text has one definition, whatever its keyword. A method marked `#[Given]` and
  `#[When]` with the same text is defined twice and fails every scenario; give it one of them, or
  two different texts ("the owner corrected", "the owner corrects").
- PHPStan reads no `@param` PHPDoc on an arrow function, so a handler typed there loses what the
  PHPDoc said (`Invalid<InvalidName>` read as `Invalid`). A handler taking `Invalid<X>`, or
  anything only PHPDoc can say, is a class with a typed `__invoke()`, or a named function.
- `Pipeline::validateAll()` gives each part's value with its type widened: a part giving a
  `non-empty-string` arrives as `string`. The step after it takes the wider type, and checks the
  value again where the narrower one matters (a value object's `from()`).
- The container builds a use case's steps when `Pipelines::run()` resolves it, before its run
  starts: a dependency that can't be built (the database not there when `PDO` is made) throws from
  `Pipelines::run()`, and no run of the use case is kept. Over HTTP the request's run is kept (the
  GraphQL stage broke).
