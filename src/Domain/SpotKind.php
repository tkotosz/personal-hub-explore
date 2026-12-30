<?php

declare(strict_types=1);

namespace App\Domain;

/** What kind of place a spot is. */
enum SpotKind: string
{
    case Waterfall = 'waterfall';
    case Water = 'water';
    case Beach = 'beach';
    case Mountain = 'mountain';
    case Viewpoint = 'viewpoint';
    case Gorge = 'gorge';
    case Cave = 'cave';
    case Nature = 'nature';
    case Town = 'town';
    case Castle = 'castle';
    case Sight = 'sight';
    case Food = 'food';
    case Stay = 'stay';
    case Activity = 'activity';
    /** A way to go: a bike ride, a hike, a stretch of river. */
    case Route = 'route';
    case Other = 'other';
}
