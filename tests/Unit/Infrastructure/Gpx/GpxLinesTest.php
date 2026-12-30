<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Gpx;

use App\Infrastructure\Gpx\GpxLines;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GpxLinesTest extends TestCase
{
    private const string TRACK = '<trk><name>Ride</name><trkseg><trkpt lat="1.5" lon="2"><ele>7</ele></trkpt>'
        . '<trkpt lat="1.6" lon="2.1"/></trkseg>'
        . '<trkseg><trkpt lat="3" lon="-4"/><trkpt lat="3" lon="-5"/></trkseg></trk>';
    private const string ROUTE = '<rte><rtept lat="8" lon="9"/><rtept lat="8.5" lon="9.5"/></rte>';
    private const array TRACK_LINES = [[[1.5, 2.0], [1.6, 2.1]], [[3.0, -4.0], [3.0, -5.0]]];

    /** @return iterable<string, array{string, list<list<array{float, float}>>}> */
    public static function files(): iterable
    {
        yield 'a track in two parts' => [self::gpx(self::TRACK), self::TRACK_LINES];
        yield 'a planned route' => [self::gpx(self::ROUTE), [[[8.0, 9.0], [8.5, 9.5]]]];
        yield 'both: the track' => [self::gpx(self::ROUTE . self::TRACK), self::TRACK_LINES];
        yield 'an empty track and a planned route' => [
            self::gpx('<trk><trkseg/></trk>' . self::ROUTE),
            [[[8.0, 9.0], [8.5, 9.5]]],
        ];
        yield 'a namespace with a prefix' => [
            '<g:gpx xmlns:g="http://www.topografix.com/GPX/1/1"><g:trk><g:trkseg><g:trkpt lat="1" lon="2"/>'
            . '<g:trkpt lat="1" lon="3"/></g:trkseg></g:trk></g:gpx>',
            [[[1.0, 2.0], [1.0, 3.0]]],
        ];
        yield 'a point without a place' => [
            self::gpx('<trk><trkseg><trkpt lat="1" lon="2"/><trkpt lat="north" lon="2"/><trkpt/>'
                . '<trkpt lat="1" lon="3"/></trkseg></trk>'),
            [[[1.0, 2.0], [1.0, 3.0]]],
        ];
        yield 'only places' => [self::gpx('<wpt lat="1" lon="2"/>'), []];
        yield 'a page' => ['<!DOCTYPE html><html><body><p>Not <b>found</p></html>', []];
        yield 'nothing' => ['', []];
    }

    /** @param list<list<array{float, float}>> $lines */
    #[DataProvider('files')]
    public function testTheLinesInAFile(string $file, array $lines): void
    {
        self::assertSame($lines, GpxLines::of($file));
    }

    public function testNothingIsReadFromElsewhere(): void
    {
        $secret = __FILE__;
        $file = "<!DOCTYPE gpx [<!ENTITY a SYSTEM \"file://$secret\"><!ENTITY b \"5\">]>"
            . '<gpx><trk><name>&a;</name><trkseg><trkpt lat="1" lon="2"/><trkpt lat="1" lon="3"/></trkseg></trk></gpx>';

        self::assertSame([[[1.0, 2.0], [1.0, 3.0]]], GpxLines::of($file));
    }

    private static function gpx(string $content): string
    {
        return "<?xml version=\"1.0\"?>\n"
            . "<gpx version=\"1.1\" xmlns=\"http://www.topografix.com/GPX/1/1\">$content</gpx>";
    }
}
