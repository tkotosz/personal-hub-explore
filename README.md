# explore

A [personal-hub](https://github.com/tkotosz/personal-hub) app built with the
[Turnout](https://turnout.readthedocs.io/) framework: everywhere the owner has been, from all their
activities and photos. It has three levels: the countries of the
world, the regions of a country, and the towns of a region; and beside them the summits they reached.

- **What counts:** every activity with a route, in each region the route went through, and every photo
  with a position. **What is virtual never counts,** every sport that begins with `virtual_`:
  the roads of a game were not visited, so it was nowhere.
- **Towns:** a town counts when a route or a photo was within a kilometer of its center, inside its border.
  So does one with 20 or more photos inside its border: the center of a big town can be far from what
  there is to see. If less was inside its border, it was passed: shown too, but still to visit.
- **Summits:** a peak or a pass counts when a route or a photo came within 70 meters of it, or within 100 meters at its
  height, a pass within 250: "Borders and summits" below. The owner can say that they were not on one: then its photos do not count.
- **By hand:** the owner can say that they were in a country, a region or a town, with a year if they
  know it, or that they were not. Their word always wins.
- **Filters:** by source, sports and period. The service filters, as it counts the days.
- **Reading:** the worker asks the service `activities` for a list of them every 5 minutes, and for the full
  recording of each one that is new or changed, once that service has read its file. It asks `photos` every hour,
  and reads them only after an import. Everything is looked up again when a border or a
  peak changed.
- **What is kept:** for each activity and photo its id, sport, time and day, and which regions and towns it was
  in, with when it entered and reached each town, and the summits it reached, with when and how close. One that was nowhere is kept too, as looked up.
  Its route and position are not kept. Of every activity also when it ended, once that is known, and whether it is kept off the owner's site.
- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`): `exploreCountries`,
  `exploreCountry(code)`, `exploreRegion(id)`, `exploreRegionBorders(ids)`, `exploreTowns`, `exploreTown(id)`,
  `exploreSummits`, `exploreSummit(id)`, `exploreStatus`, `placesReached(ids)`, `summits`, `peaks(country)`,
  `summitsStatus`, `sitePlaces`, and `markExplored`, `unmarkExplored`, `ignoreSummitPhotos(id, ignore)`,
  `showSitePlaces(isShown)`; for the spots `spots`, `spot(id)`, `spotsNear(id)`,
  `mapPlaces(query)`, `mapRoutes(query, near)`, and `saveSpot`, `changeSpot`, `mergeSpots`, `setSpotRoute`,
  `removeSpotRoute`, `removeSpot`.
  Borders are fields of their own (`shape`): leave them out when they are not needed.
- **Public GraphQL** at `/graphql/public` (`schema/public.graphql`): `publicPlaces`, for the map on the owner's site:
  "On the owner's site" below.
- **The towns and summits of an activity** (`Activity.towns`, `Activity.summits`) are this service's too, in place of
  the ones the service `activities` gave: fields of its type, added by the gateway. So are `summits`, `peaks(country)`
  and `summitsStatus`. What is told of an activity (`placesReached`, `summits` and the two fields) counts activities
  only, no photos, also in what is new; `exploreSummits` and `peaks` count both. A service that needs those of many activities
  asks `placesReached`, which tells apart having reached nothing, not looked up yet, and being looked up again.
- **Places to visit:** the places the owner saw in videos and wants to go to, on a map of their own: "Spots" below.
- **Events:** it consumes `activities.activity.keptOffSite` and `activities.activity.putBackOnSite` ("On the owner's site"
  below), from its queue `explore`, and publishes none, so there is no outbox.
- `GET /health`, `GET /metrics` (`explore_seen`, `explore_countries_waiting`, `explore_towns`,
  `explore_landmarks`, `explore_site_places_bytes`, `explore_readings_failing`); JSON logs, traces, migrations in the `-migrate` container, as
  personal-hub's service contract asks. Kept in its own database.
- **Failed runs** kept to replay, a span for every Turnout run and stage, `runId` in the log line
  of a step that threw: see below.

## Borders and summits

**Countries** come with the image: [Natural Earth](https://www.naturalearthdata.com/), 1:50 million, public
domain, in `data/countries.json` (`bin/make-countries` makes it). They are drawn on the world map, and
give a first guess of what lies where. They are exact to a few kilometers only.

**Regions** come from [OpenStreetMap](https://www.openstreetmap.org/copyright) through a public Overpass API
server: the counties, provinces, departments or states of a country. A country's are read the first time
something was found in it, and again every 30 days, one country a minute at most. Only the country's code
is sent. The data is under the ODbL: whatever shows it says "© OpenStreetMap contributors".

Which borders are a country's regions differs by country. The table is in
`src/Infrastructure/OpenStreetMap/RegionLevels.php`: every country of Europe, checked against the official
number of its regions. For another country it takes the borders of level 4 with a code in ISO 3166-2, which
is right for most, but not checked. A country without regions is one region, itself.

**The regions decide** where something was, because their borders are exact to about 50 meters. A place that
is in no known region asks for the regions of the countries near it. When all of them are known it is off the
coast, and counts for the nearest region within 10 kilometers.

**Towns** come from OpenStreetMap too: every place with a local government of its own, with its border and its
center. They are read only for the countries in the setting `TOWN_COUNTRIES`, and only once the owner was there:
right after the country's regions, each time those are read. Name a country there once the number of its towns
was compared with the official one. A country taken out keeps the towns it has.

- Which borders are a country's towns is in `src/Infrastructure/OpenStreetMap/TownLevels.php`.
- **The center** is the point the map names in the border. Where it names none, it is the settlement inside with
  the town's name, else the largest one. In a town without any the border alone decides.
- **The way between two points** of a route is looked at every 25 meters, but not over a pause.
- **A town is in the region** its center is in. A city can be a region and a town in one border, with one id:
  a mark on it is about both.

**Summits** are OpenStreetMap's named peaks, volcanoes and passes. They are read as the towns are, for the countries in
the setting `PEAK_COUNTRIES`: right after the country's regions, each time those are read. So a country in the setting
is read only once an activity, a photo or a mark is there. A list less than half as long as the last one is not
believed.

- **Reached** is within 70 meters of the peak's point, or within 100 meters when the height recorded there is the
  summit's, give or take 10 meters: the point is often a tower or a stone a few steps from where the way ends, while a
  road passing below a top is much lower. A pass is wide and its point somewhere on it, so at its height 250 meters are
  close enough. A photo has no height, so for it 70 meters is all.
- **Once a recording:** when it was closest. Two peaks within 400 meters, with the name of one in the other's, are one
  summit that is on the map twice.
- **A peak the map lost** is kept, flagged as gone, and so are the visits to it, unless the map has the same summit under
  another id now and that one was reached too.
- **A photo with a wrong position** can put the owner on a summit they never saw. They say so with `ignoreSummitPhotos`,
  about the summit and not about the photo: its photos count no more, also when the map gives it another id later.
- They are kept in tables for **landmarks**, places that are one point, in layers. The summits are the first layer.

## Spots

A **spot** is a place the owner wants to visit: a name, a kind, a point, a note, and **references**, the videos and
pages that showed it. Once the owner was there it is marked and kept. Nothing here counts as visited in the levels
above, and a spot never asks for a country's borders. In the code a `Place` is a country, a region or a town.

- **A star** (`isStarred`) is on those the owner really dreams of. `saveSpot` can give one to a spot that is there already, and
  never takes one away: `changeSpot` does. `spots(starred: true)` gives those with one.
- **Other services refer to a spot by its id:** `Spot` is an entity of the gateway. One that was removed, or merged into
  another, is null there.
- **Changes wait for each other** (one lock for all spots), so a star and a note that come at once are both kept.
- **The same place is one spot.** `saveSpot` adds to the spot with the same id in OpenStreetMap, or with the same name
  within 2 kilometers, as the map often has a sight twice. When it is not certain it saves nothing and gives the similar
  ones (`SameSpot`); the caller then says which it is (`addTo`), or that it is another one (`isAnother`).
- **One address, many spots:** a video can show ten places. Addresses are written in one way (`WebAddress`): without
  what only tracks who shared them, YouTube's always as `watch?v=`.
- **The country** is what the caller says, else worked out from the borders that come with the image.
- **`mapPlaces`** looks a name up with [Nominatim](https://nominatim.org), OpenStreetMap's search. Only the words are
  sent, at most once a second (its usage policy), however many ask: they wait for each other (`Pace`).
- **A route** is a spot with a line (`setSpotRoute`): a bike ride, a hike. The spot is at its start, and moves only with
  it. The line comes from one of:
  - a **GPX file**: its web address (`gpxUrl`), or its lines when it was read already (`lines`). Its tracks, or its
    planned routes when it has none.
  - **marked routes of OpenStreetMap** (`mapIds`), one after the other, as a long one is there in parts. `mapRoutes`
    finds them by name around and between some points. The ways in the map are put into one line; ways beside the route
    are left out. Where the ways there and back differ, both are in it, so its length is a little too long.
  - **places it goes through** (`stops`), when nothing better is known: straight lines, and `isExact` is false.
- **What is near** (`spotsNear`) is measured from line to line, or to the point of a spot without one, with how far along
  each route the place is. What is within 50 meters meets.
- **A GPX file is only got from the public web:** the client it is asked with refuses every address inside the network
  the service runs in, also behind a name or a redirect. At most 20 MB and 200,000 points.

## On the owner's site

The owner can show where they have been on the map of a site of their own, to everybody (`showSitePlaces`). It is one
switch for all of it, off at first.

- **What is there:** the countries, regions and towns the hub counts as visited, by the activities, the photos and the
  marks, and the summits reached. A town they only passed is not, and a summit only photos reached that do not count
  neither. In a country or a region they said they were not in, no summit is there either, as no town is, nor one across its
  border that was reached only by what was nowhere else. On the hub's own map both stay, where the borders would have to be
  read for it each time. Of each only its name and shape, or its point and height, and how much they were there: no id, no day, no
  number of photos. All are sorted by name, so the order says nothing either.
- **How much** is a number from 1 to 5 by the days there: 2 from 2 days on, 3 from 5, 4 from 15, 5 from 50; 1 is a single
  day, or only a mark. Each step is about three times the one before: most places have a few days, those near home
  hundreds. It is the same scale for countries, regions and towns.
- **Shapes** are simplified again: countries to a kilometer, regions to 500 meters, towns to 100, with 4 decimals. An
  outline that gets narrower than that is left out; the largest one of a place always stays.
- **Kept off:** an activity with `isOffSite` (the service `activities` says so) counts for nothing there, nor do the
  photos taken from its start to its end. In the hub all of it still counts. Until the activities were read with that
  field once nothing is made.
- **The last 24 hours** are never there: no activity that ended and no photo that was taken since. A photo taken during an
  activity waits for the end of that one.
- **When an activity ended** is what `activities` says (`endedAt`), its pauses included. It is null there until the
  activity's file was read. Until then the activity is not on the site, and no photo from its start on is.
- **A copy, made for it:** all of it is one row (`site_places`), and the public API reads nothing else. It is made anew
  once a night, at 2 in UTC. When the owner marks a place, ignores the photos of a summit or turns the switch on, it is made
  anew in the same request, which takes a second or two longer then, and more once they said of a place that they were not
  there, as the borders around the summits are read for it.
- **What is kept off** the worker hears of in an event, within about a minute, and then needs no answer from anyone.
  That one is put back is only a reason to read the list of the activities, as it may be kept off again by then. Without
  the event it is noticed when the list is read the next time, every 5 minutes, also while everything is looked up again.
  Both take longer while the borders, towns or peaks of a country are being read, and the reading 15 minutes after one
  that failed.
- **What turned out to be virtual, or is gone:** an activity leaves the site as soon as the list of the activities says so, like
  one that is kept off, before any recording is read. A photo that is gone or was changed leaves it once all photos were read,
  which is every hour. Something new comes with the night.
- **One at a time:** the places are never made twice at the same time, so the last ones are always those with all the
  owner said. They are only written when they are others.
- **Taken off,** the row is deleted. There is one only while the places are shown.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver) is kept as a file
in `var/traces/`, on the volume `explore-traces` (it lasts across versions). Only the failed runs,
without values (requests and data may be personal): what ran, on which rail, how long, and what
threw where. At most 200 a pipeline, the oldest removed first. The tests keep none. Every run and stage is also a span in the
traces (`tkotosz/turnout-opentelemetry`), inside the request's span.

The log line of a step that threw names its run (`runId` beside `traceId`);
so does its span in the monitoring (`turnout.run_id`). The run's file is
`var/traces/<pipeline>/<runId>.json`, its pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from where it runs (personal-hub's
`bin/run-fetch explore <run id>` does, and prints the folder), then, here, on the host:

```sh
vendor/bin/turnout view --traces <that folder>   # on boards, in the browser
vendor/bin/turnout run <run id> --traces <that folder>   # as text
```

In a running container: `vendor/bin/turnout runs --failed`.

## Working on it

```sh
make test      # Behat and PHPUnit, with a PostgreSQL of their own
make lint      # PHPStan (level max, the layers) and PHPCS
```

They need only Docker. To run a checkout on a local personal-hub: `make dev service=explore` there; its
`make contract-verify` checks the service with the others.

## The image

`tkotosz/personal-hub-explore:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`,
`/graphql/public`, `/health`, `/metrics`. Over HTTPS the HTTP server asks Nominatim, an Overpass API server (for `mapRoutes` and
`mapIds`) and whatever address of a GPX file it is given, and the worker an Overpass API server. The worker keeps
its answer in `/tmp` while it reads it: some 200 MB for the towns of the largest countries.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f`; for the worker and `db:migrate` |
| `SERVICE_TOKEN` | This service's token for the platform's other services |
| `ACTIVITIES_URL` | The admin subgraph of `activities`, a version that has `ActivityOverview.isOffSite` and `endedAt`, which has to run first: without them no activity can be read; empty: `http://activities:8080/graphql/admin` |
| `PHOTOS_URL` | The admin subgraph of `photos`; empty: `http://photos:8080/graphql/admin` |
| `OVERPASS_URL` | The Overpass API server; empty: `https://overpass-api.de/api/interpreter` |
| `NOMINATIM_URL` | OpenStreetMap's search; empty: `https://nominatim.openstreetmap.org/search` |
| `TOWN_COUNTRIES` | The countries whose towns are read, by their codes: `FR,ES`; empty: none |
| `PEAK_COUNTRIES` | The countries whose peaks and passes are read, in the same way; empty: none |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts: the migrations, the queue and its bindings |
| `vendor/bin/turnout worker:run` | All the time, one of it: reads the borders, the activities and the photos, renews the places on the site, handles the events |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `explore-traces` on the hub.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/`, `src/Application/<UseCase>/`
(`ReadRegions`, `ReadTowns`, `ReadPeaks`, `ReadTraces`, `ShowCountries`, `MarkPlace`, `ShowOnSite`, …), `src/Infrastructure/` (PostgreSQL,
OpenStreetMap, the platform's services, in memory), and the ways in: `src/Presentation/Http/` and
`src/Presentation/Cli/` (`db:migrate`, the worker) and `src/Presentation/Events/` (the queue). The five kinds of tests: `features/` (Behat),
`tests/Unit/`, `tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL), `tests/EndToEnd/`. They run on an
invented world (`tests/Support/InventedWorld.php`).
