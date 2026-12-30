<?php

declare(strict_types=1);

namespace App\Infrastructure\OpenStreetMap;

use App\Domain\CountryCode;
use App\Domain\FoundOnMap;
use App\Domain\InvalidValue;
use App\Domain\MapId;
use App\Domain\MapSearch;
use App\Domain\Position;
use App\Domain\SourceUnavailable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * OpenStreetMap's own search. Its usage policy allows one search a second and wants to know who asks; whoever shows
 * what it gives names "© OpenStreetMap contributors". Only the words searched for are sent.
 */
final readonly class Nominatim implements MapSearch
{
    private const int MOST = 10;
    private const int SECONDS = 8;
    private const string USER_AGENT = 'personal-hub-explore/1.0';

    public function __construct(private HttpClientInterface $http, private string $url, private Pace $pace)
    {
    }

    public function find(string $words, ?CountryCode $country): array
    {
        $this->pace->wait();
        try {
            $found = $this->http->request('GET', $this->url, [
                'query' => [
                    'q' => $words,
                    'format' => 'jsonv2',
                    'addressdetails' => 1,
                    'accept-language' => 'en',
                    'limit' => self::MOST,
                    ...$country === null ? [] : ['countrycodes' => strtolower($country->asString())],
                ],
                'headers' => ['User-Agent' => self::USER_AGENT],
                'timeout' => self::SECONDS,
                'max_duration' => self::SECONDS,
            ])->toArray();
        } catch (ExceptionInterface $exception) {
            throw new SourceUnavailable('OpenStreetMap did not answer the search.', $exception);
        }

        return array_values(array_filter(array_map(self::place(...), $found)));
    }

    /** Null for what has no name of its own, such as a house number. */
    private static function place(mixed $found): ?FoundOnMap
    {
        if (!is_array($found)) {
            return null;
        }
        $name = $found['name'] ?? null;
        $type = $found['osm_type'] ?? null;
        $number = $found['osm_id'] ?? null;
        $latitude = $found['lat'] ?? null;
        $longitude = $found['lon'] ?? null;
        if (
            !is_string($name) || $name === '' || !is_string($type) || !is_int($number)
            || !is_numeric($latitude) || !is_numeric($longitude)
        ) {
            return null;
        }
        $id = MapId::from("$type/$number");
        $position = Position::from((float) $latitude, (float) $longitude);
        if ($id instanceof InvalidValue || $position instanceof InvalidValue) {
            return null;
        }
        $address = is_array($found['address'] ?? null) ? $found['address'] : [];
        $code = is_string($address['country_code'] ?? null) ? strtoupper($address['country_code']) : '';
        $country = CountryCode::from($code);

        return new FoundOnMap(
            $id,
            $name,
            is_string($found['display_name'] ?? null) ? $found['display_name'] : $name,
            is_string($found['type'] ?? null) ? $found['type'] : '',
            $position,
            $country instanceof CountryCode ? $country : null,
        );
    }
}
