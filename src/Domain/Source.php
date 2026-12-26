<?php

declare(strict_types=1);

namespace App\Domain;

/** What says that the owner was somewhere. */
enum Source: string
{
    case Activity = 'activity';
    case Photo = 'photo';
}
