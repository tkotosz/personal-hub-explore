<?php

declare(strict_types=1);

namespace App\Application\IgnoreSummitPhotos\Component;

use App\Application\ExploredSummits;
use App\Application\IgnoreSummitPhotos\Data\PhotosOnSummit;
use App\Application\SiteLayer;
use App\Domain\ExploredSummit;
use App\Domain\IgnoredPhotos;
use App\Domain\NoSuchPlace;

/** Only of a summit an activity or a photo reached: about another one there is nothing to say. */
final readonly class KeepWhetherPhotosCount
{
    public function __construct(
        private ExploredSummits $summits,
        private IgnoredPhotos $ignored,
        private SiteLayer $site,
    ) {
    }

    public function __invoke(PhotosOnSummit $command): ExploredSummit|NoSuchPlace
    {
        $summit = $this->find($command->summit);
        if ($summit === null) {
            return new NoSuchPlace();
        }
        if ($command->ignore) {
            $this->ignored->ignoreOn($summit->peak);
        } else {
            // said when the map had the summit under another id, it is taken back too
            foreach (array_filter($this->ignored->summits(), $summit->peak->isTheSummit(...)) as $peak) {
                $this->ignored->countOn($peak);
            }
        }
        $this->site->renew();

        return $this->find($command->summit) ?? new NoSuchPlace();
    }

    private function find(string $id): ?ExploredSummit
    {
        return array_find(
            $this->summits->all(),
            static fn (ExploredSummit $summit): bool => $summit->peak->id->asString() === $id,
        );
    }
}
