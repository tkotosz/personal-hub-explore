<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** How far a source is read. */
final readonly class SourceReading
{
    /** An activity is wanted soon after it came in: its towns go into its description. */
    private const int MINUTES_ACTIVITIES = 5;
    private const int MINUTES_PHOTOS = 60;
    private const int MINUTES_AFTER_FAILURE = 15;
    /**
     * The version of the activities: that it was asked which of them are kept off the owner's site. A list read by an
     * image that did not ask has none.
     */
    public const string WITH_OFF_SITE = 'with those off the site';

    public function __construct(
        public Source $source,
        /** When all of it was last read; null before the first time. */
        public ?DateTimeImmutable $readAt = null,
        /** When it was last asked whether there is something new. */
        public ?DateTimeImmutable $askedAt = null,
        /** The borders everything was looked up in then (`Regions::version()`). */
        public string $borders = '',
        /** What the photos were then (`TraceSource::photosVersion()`); `WITH_OFF_SITE` for the activities. */
        public string $version = '',
        /** Why it could not be read the last time; null when it could. */
        public ?string $problem = null,
    ) {
    }

    /**
     * Every few minutes, the photos every hour; sooner when the borders changed, as all has to be looked up again;
     * later after a failure.
     */
    public function isDueAt(DateTimeImmutable $now, string $borders): bool
    {
        $minutes = $this->source === Source::Activity ? self::MINUTES_ACTIVITIES : self::MINUTES_PHOTOS;

        return match (true) {
            $this->askedAt === null => true,
            $this->problem !== null => $now >= $this->askedAt->modify('+' . self::MINUTES_AFTER_FAILURE . ' minutes'),
            $borders !== $this->borders => true,
            default => $now >= $this->askedAt->modify("+$minutes minutes"),
        };
    }

    /** Whether everything was looked up in these borders. */
    public function isIn(string $borders): bool
    {
        return $this->readAt !== null && $this->borders === $borders;
    }

    /** Whether it is known which activities are kept off the owner's site. Until then nothing may go there. */
    public function knowsOffSite(): bool
    {
        return $this->version === self::WITH_OFF_SITE;
    }

    public function hasNothingNew(string $borders, string $version): bool
    {
        return $this->isIn($borders) && $this->version === $version;
    }

    public function unchanged(DateTimeImmutable $at): self
    {
        return new self($this->source, $this->readAt, $at, $this->borders, $this->version);
    }

    public function done(DateTimeImmutable $at, string $borders, string $version): self
    {
        return new self($this->source, $at, $at, $borders, $version);
    }

    public function failed(DateTimeImmutable $at, string $problem): self
    {
        return new self($this->source, $this->readAt, $at, $this->borders, $this->version, $problem);
    }
}
