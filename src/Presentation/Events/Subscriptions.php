<?php

declare(strict_types=1);

namespace App\Presentation\Events;

/**
 * The events the service listens to: its queue on the `events` exchange (named after the service; the platform lets its
 * broker user use only `explore` and `explore.*`) and the routing keys bound to it: the owner keeps an activity off the
 * map of their site, or puts it back. `db:migrate` declares them; the worker consumes them.
 */
final readonly class Subscriptions
{
    public const string QUEUE = 'explore';
    public const string KEPT_OFF = 'activities.activity.keptOffSite';
    public const string PUT_BACK = 'activities.activity.putBackOnSite';

    /** @var list<string> */
    public const array PATTERNS = [self::KEPT_OFF, self::PUT_BACK];
}
