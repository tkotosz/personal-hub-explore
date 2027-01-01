<?php

declare(strict_types=1);

namespace App\Application\SaveSpot\Component;

use App\Application\FindSpot;
use App\Application\SaveSpot\Data\CheckedSpot;
use App\Application\SaveSpot\Data\ReferenceToSave;
use App\Application\SaveSpot\Data\SpotToSave;
use App\Domain\Countries;
use App\Domain\CountryAt;
use App\Domain\CountryCode;
use App\Domain\InvalidValue;
use App\Domain\MapId;
use App\Domain\NoSuchSpot;
use App\Domain\Position;
use App\Domain\SpotName;
use App\Domain\SpotNote;
use App\Domain\WebAddress;

/** Every value checked, the country worked out when it is not said. */
final readonly class CheckSpot
{
    private const int MOST_REFERENCES = 20;
    private const int LONGEST_TITLE = 300;

    public function __construct(
        private FindSpot $spots,
        private Countries $countries,
        private CountryAt $countryAt,
    ) {
    }

    public function __invoke(SpotToSave $command): CheckedSpot|InvalidValue|NoSuchSpot
    {
        $name = SpotName::from($command->name);
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $position = Position::from($command->latitude, $command->longitude);
        if ($position instanceof InvalidValue) {
            return $position;
        }
        $mapId = $command->mapId === null ? null : MapId::from($command->mapId);
        if ($mapId instanceof InvalidValue) {
            return $mapId;
        }
        $country = $command->country === null ? $this->countryAt->find($position) : $this->country($command->country);
        if ($country instanceof InvalidValue) {
            return $country;
        }
        $note = SpotNote::from($command->note ?? '');
        if ($note instanceof InvalidValue) {
            return $note;
        }
        $references = self::references($command->references);
        if ($references instanceof InvalidValue) {
            return $references;
        }
        $addTo = $command->addTo === null ? null : $this->spots->by($command->addTo, 'addTo');
        if ($addTo instanceof NoSuchSpot) {
            return $addTo;
        }

        return new CheckedSpot(
            $name,
            $command->kind,
            $position,
            $mapId,
            $country,
            $note,
            $references,
            $addTo?->id,
            $command->isAnother,
            $command->isStarred,
        );
    }

    private function country(string $code): CountryCode|InvalidValue
    {
        $country = CountryCode::from($code);

        return $country instanceof CountryCode && $this->countries->of($country) !== null
            ? $country
            : new InvalidValue('countryCode', 'INVALID', 'There is no country with this code.');
    }

    /**
     * @param list<ReferenceToSave> $references
     * @return list<array{WebAddress, ?string}>|InvalidValue
     */
    private static function references(array $references): array|InvalidValue
    {
        if (count($references) > self::MOST_REFERENCES) {
            $most = sprintf('At most %d references at once.', self::MOST_REFERENCES);

            return new InvalidValue('references', 'INVALID', $most);
        }
        $checked = [];
        foreach ($references as $index => $reference) {
            $address = WebAddress::from($reference->url, "references.$index.url");
            if ($address instanceof InvalidValue) {
                return $address;
            }
            $title = trim($reference->title ?? '');
            $checked[$address->asString()] ??= [
                $address,
                $title === '' ? null : mb_substr($title, 0, self::LONGEST_TITLE),
            ];
        }

        return array_values($checked);
    }
}
