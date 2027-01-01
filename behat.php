<?php

declare(strict_types=1);

use App\Tests\Application\ChangeSpotContext;
use App\Tests\Application\DrawBordersContext;
use App\Tests\Application\ExploreContext;
use App\Tests\Application\IgnoreSummitPhotosContext;
use App\Tests\Application\MarkPlaceContext;
use App\Tests\Application\ReadPeaksContext;
use App\Tests\Application\ReadRegionsContext;
use App\Tests\Application\ReadTownsContext;
use App\Tests\Application\ReadTracesContext;
use App\Tests\Application\SaveSpotContext;
use App\Tests\Application\SearchMapContext;
use App\Tests\Application\ShowCountriesContext;
use App\Tests\Application\ShowDaysContext;
use App\Tests\Application\ShowExploredSummitsContext;
use App\Tests\Application\ShowOnSiteContext;
use App\Tests\Application\ShowPeaksContext;
use App\Tests\Application\ShowPlacesReachedContext;
use App\Tests\Application\ShowRegionsContext;
use App\Tests\Application\ShowSpotsContext;
use App\Tests\Application\ShowStatusContext;
use App\Tests\Application\ShowSummitsContext;
use App\Tests\Application\ShowSummitsStatusContext;
use App\Tests\Application\ShowTownsContext;
use App\Tests\Application\SpotRoutesContext;
use App\Tests\Application\SpotsContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory adapters
// (TestContainer, made anew for each scenario). Behat gives each context, and each step, the
// services they name by type (`autowire`). Every context is listed here: the shared ones first,
// then one per use case. The ways in are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            ExploreContext::class,
            SpotsContext::class,
            ReadRegionsContext::class,
            ReadTracesContext::class,
            ShowCountriesContext::class,
            ShowRegionsContext::class,
            ReadTownsContext::class,
            ReadPeaksContext::class,
            ShowTownsContext::class,
            ShowPlacesReachedContext::class,
            ShowSummitsContext::class,
            ShowExploredSummitsContext::class,
            IgnoreSummitPhotosContext::class,
            ShowPeaksContext::class,
            ShowSummitsStatusContext::class,
            ShowDaysContext::class,
            ShowStatusContext::class,
            ShowOnSiteContext::class,
            DrawBordersContext::class,
            MarkPlaceContext::class,
            SaveSpotContext::class,
            ChangeSpotContext::class,
            ShowSpotsContext::class,
            SearchMapContext::class,
            SpotRoutesContext::class,
        ),
    ),
);
