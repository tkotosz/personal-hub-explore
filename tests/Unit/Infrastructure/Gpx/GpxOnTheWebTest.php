<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Gpx;

use App\Domain\SourceUnavailable;
use App\Domain\TrackFiles;
use App\Domain\WebAddress;
use App\Infrastructure\Gpx\GpxOnTheWeb;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Turnout\Kernel;

final class GpxOnTheWebTest extends TestCase
{
    public function testGetsAFile(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url): MockResponse {
            self::assertSame(['GET', 'https://example.com/ride.gpx'], [$method, $url]);

            return new MockResponse(
                '<gpx><trk><trkseg><trkpt lat="1" lon="2"/><trkpt lat="1" lon="3"/></trkseg></trk></gpx>',
            );
        });

        self::assertSame(
            [[[1.0, 2.0], [1.0, 3.0]]],
            new GpxOnTheWeb($http)->read(WebAddress::fromTrusted('https://example.com/ride.gpx')),
        );
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function noFiles(): iterable
    {
        yield 'not there' => [new MockResponse('', ['http_code' => 404])];
        yield 'not reached' => [new MockResponse('', ['error' => 'No route'])];
        yield 'too large' => [new MockResponse((static function (): iterable {
            for ($i = 0; $i < 21; $i++) {
                yield str_repeat(' ', 1_000_000);
            }
        })())];
    }

    #[DataProvider('noFiles')]
    public function testNoFile(MockResponse $response): void
    {
        $this->expectException(SourceUnavailable::class);

        new GpxOnTheWeb(new MockHttpClient($response))->read(WebAddress::fromTrusted('https://example.com/ride.gpx'));
    }

    /** @return iterable<string, array{string}> */
    public static function insideAddresses(): iterable
    {
        yield 'this computer' => ['http://127.0.0.1:8080/health'];
        yield 'the network it runs in' => ['http://172.17.0.1/ride.gpx'];
        yield 'at home' => ['http://192.168.1.1/ride.gpx'];
        yield 'what a cloud tells its machines' => ['http://169.254.169.254/ride.gpx'];
    }

    /** The client the service is made with, not one of the test's: none of these is ever asked. */
    #[DataProvider('insideAddresses')]
    public function testNothingInsideTheNetworkIsAsked(string $url): void
    {
        $files = Kernel::boot(dirname(__DIR__, 4))->container()->get(TrackFiles::class);

        try {
            $files->read(WebAddress::fromTrusted($url));
            self::fail('It was asked');
        } catch (SourceUnavailable $exception) {
            self::assertStringContainsString('is blocked', $exception->getPrevious()?->getMessage() ?? '');
        }
    }
}
