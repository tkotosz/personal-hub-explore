<?php

declare(strict_types=1);

namespace App\Application\SetSpotRoute\Component;

use App\Application\NameCountry;
use App\Application\SetSpotRoute\Data\FoundRoute;
use App\Application\ShownSpot;
use App\Domain\CountryAt;
use App\Domain\Spots;

/** The spot moves to the start of its line, and so perhaps to another country. */
final readonly class KeepRoute
{
    public function __construct(private Spots $spots, private CountryAt $countryAt, private NameCountry $show)
    {
    }

    public function __invoke(FoundRoute $found): ShownSpot
    {
        $spot = $found->spot->withRoute(
            $found->route,
            $this->countryAt->after($found->spot->country, $found->route->start()),
        );
        $this->spots->put($spot);

        return $this->show->of($spot);
    }
}
