<?php

declare(strict_types=1);

namespace App\Application\DrawBorders;

use App\Application\DrawBorders\Component\ReadBorders;
use App\Application\DrawBorders\Data\BordersToDraw;
use App\Application\DrawBorders\Data\DrawnBorders;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: borders to draw on a map. */
final readonly class DrawBorders
{
    /** @return Pipeline<BordersToDraw, DrawnBorders, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(BordersToDraw::class, 'Draw borders')
            ->pipe(ReadBorders::class);
    }
}
