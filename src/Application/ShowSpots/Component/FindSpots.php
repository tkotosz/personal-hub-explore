<?php

declare(strict_types=1);

namespace App\Application\ShowSpots\Component;

use App\Application\FindSpot;
use App\Application\NameCountry;
use App\Application\ShowSpots\Data\ShownSpots;
use App\Application\ShowSpots\Data\SpotsQuery;
use App\Domain\CountryCode;
use App\Domain\Folded;
use App\Domain\InvalidValue;
use App\Domain\Spot;
use App\Domain\SpotReference;
use App\Domain\Spots;

final readonly class FindSpots
{
    public function __construct(private Spots $spots, private FindSpot $find, private NameCountry $show)
    {
    }

    public function __invoke(SpotsQuery $query): ShownSpots|InvalidValue
    {
        if ($query->id !== null) {
            $spot = $this->find->by($query->id);

            return new ShownSpots($spot instanceof Spot ? [$this->show->of($spot)] : []);
        }
        $country = $query->country === null ? null : CountryCode::from($query->country);
        if ($country instanceof InvalidValue) {
            return new InvalidValue('countryCode', $country->code, $country->message);
        }
        $text = trim($query->text ?? '') === '' ? null : Folded::of($query->text ?? '');
        $found = array_filter($this->spots->all(), static fn (Spot $spot): bool
            => ($query->been ?? $spot->been) === $spot->been
            && ($query->isStarred ?? $spot->isStarred) === $spot->isStarred
            && ($country === null || ($spot->country?->equals($country) ?? false))
            && ($query->kind ?? $spot->kind) === $spot->kind
            && ($text === null || self::says($spot, $text)));

        return new ShownSpots(array_map($this->show->of(...), array_values($found)));
    }

    private static function says(Spot $spot, Folded $text): bool
    {
        return array_any([
            $spot->name->asString(),
            $spot->note?->asString() ?? '',
            ...array_map(static fn (SpotReference $reference): string => $reference->title ?? '', $spot->references),
        ], static fn (string $words): bool => Folded::of($words)->holds($text));
    }
}
