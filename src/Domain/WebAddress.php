<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/**
 * The address of a video, a post or a page, written in one way: without what only tracks who shared it, and a video
 * of YouTube always by its usual address. So the same video sent twice is seen to be the same.
 */
final readonly class WebAddress
{
    private const int LONGEST = 2000;

    /** What sharing adds to an address. Those that start with `utm_` too. */
    private const array TRACKING = [
        'fbclid', 'gclid', 'igsh', 'igshid', 'si', 'feature', 'pp', 'ref_src', 'share_id', '_t', '_r',
    ];

    private const string YOUTUBE = 'youtube.com';
    private const string YOUTUBE_SHORT = 'youtu.be';
    /** The paths of YouTube that are a video, before its id. */
    private const array YOUTUBE_VIDEOS = ['shorts', 'live', 'embed'];

    private function __construct(private string $address, private string $host)
    {
    }

    public static function from(string $address, string $field = 'url'): self|InvalidValue
    {
        $address = trim($address);
        // false for what is no address: an answer, not a failure
        $parts = parse_url($address); // @phpstan-ignore theCodingMachineSafe.function
        $scheme = strtolower(is_array($parts) ? $parts['scheme'] ?? '' : '');
        $host = strtolower(is_array($parts) ? $parts['host'] ?? '' : '');
        if (
            !is_array($parts) || !in_array($scheme, ['http', 'https'], true) || !str_contains($host, '.')
            || strlen($address) > self::LONGEST || isset($parts['user']) || strpbrk($address, " \t\r\n<>\"") !== false
        ) {
            return new InvalidValue($field, 'INVALID', 'This is no web address (https://...).');
        }
        $path = $parts['path'] ?? '';
        $query = $parts['query'] ?? '';
        $site = self::withoutWww($host);
        if (in_array($site, [self::YOUTUBE, self::YOUTUBE_SHORT, 'm.' . self::YOUTUBE], true)) {
            $video = self::youtubeVideo($site, $path);
            $host = 'www.' . self::YOUTUBE;
            if ($video !== null) {
                [$path, $query] = ['/watch', rtrim("v=$video&$query", '&')];
            }
            $scheme = 'https';
        }
        $port = isset($parts['port']) ? ":{$parts['port']}" : '';
        $query = self::withoutTracking($query, $site);

        return new self("$scheme://$host$port" . ($path ?: '/') . ($query === '' ? '' : "?$query"), $host);
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $address): self
    {
        $valid = self::from($address);

        return $valid instanceof self ? $valid : throw new RuntimeException('A stored address is not one');
    }

    public function asString(): string
    {
        return $this->address;
    }

    public function equals(self $other): bool
    {
        return $this->address === $other->address;
    }

    /** Where it is from: youtube, tiktok, instagram, or the host. */
    public function site(): string
    {
        $host = self::withoutWww($this->host);

        return array_find(
            ['youtube', 'tiktok', 'instagram'],
            static fn (string $site): bool => $host === "$site.com" || str_ends_with($host, ".$site.com"),
        ) ?? $host;
    }

    private static function withoutWww(string $host): string
    {
        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    private static function youtubeVideo(string $site, string $path): ?string
    {
        $steps = array_values(array_filter(explode('/', $path), static fn (string $step): bool => $step !== ''));
        $video = match (true) {
            $site === self::YOUTUBE_SHORT => $steps[0] ?? null,
            in_array($steps[0] ?? '', self::YOUTUBE_VIDEOS, true) => $steps[1] ?? null,
            default => null,
        };

        return $video;
    }

    private static function withoutTracking(string $query, string $site): string
    {
        // all that TikTok adds is about who shared the video, and from where
        if ($site === 'tiktok.com' || str_ends_with($site, '.tiktok.com')) {
            return '';
        }

        return implode('&', array_filter(explode('&', $query), static function (string $part): bool {
            $name = strtolower(explode('=', $part, 2)[0]);

            return $name !== '' && !str_starts_with($name, 'utm_') && !in_array($name, self::TRACKING, true);
        }));
    }
}
