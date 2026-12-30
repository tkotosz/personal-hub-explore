<?php

declare(strict_types=1);

namespace App\Infrastructure\Gpx;

use App\Domain\SourceUnavailable;
use App\Domain\TrackFiles;
use App\Domain\WebAddress;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Gets a GPX file from an address somebody gave. The client it is made with must refuse addresses inside the network it
 * runs in (`config/services.php`): otherwise whoever gives an address could have the platform's own services asked.
 */
final readonly class GpxOnTheWeb implements TrackFiles
{
    private const int SECONDS = 20;
    private const int MOST_BYTES = 20_000_000;
    private const int MOST_REDIRECTS = 3;
    private const string USER_AGENT = 'personal-hub-explore/1.0';

    public function __construct(private HttpClientInterface $http)
    {
    }

    public function read(WebAddress $address): array
    {
        $file = '';
        try {
            $response = $this->http->request('GET', $address->asString(), [
                'headers' => ['User-Agent' => self::USER_AGENT],
                'timeout' => self::SECONDS,
                'max_duration' => self::SECONDS,
                'max_redirects' => self::MOST_REDIRECTS,
                'buffer' => false,
            ]);
            if ($response->getStatusCode() !== 200) {
                throw new SourceUnavailable("The address of the file answered {$response->getStatusCode()}.");
            }
            foreach ($this->http->stream($response) as $chunk) {
                $file .= $chunk->getContent();
                if (strlen($file) > self::MOST_BYTES) {
                    $response->cancel();
                    throw new SourceUnavailable('The file is too large.');
                }
            }
        } catch (ExceptionInterface $exception) {
            throw new SourceUnavailable('The file could not be got.', $exception);
        }

        return GpxLines::of($file);
    }
}
