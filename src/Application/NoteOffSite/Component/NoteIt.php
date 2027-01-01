<?php

declare(strict_types=1);

namespace App\Application\NoteOffSite\Component;

use App\Application\NoteOffSite\Data\OffSiteChange;
use App\Application\NoteOffSite\Data\OffSiteNoted;
use App\Application\SiteLayer;
use App\Domain\Source;
use App\Domain\SourceUnavailable;
use App\Domain\TraceSource;
use App\Domain\Visits;

/**
 * That an activity is kept off is believed as it is told, also while nobody can be asked. That one is put back is only
 * a reason to read the list again: the owner may have kept it off once more since. Without an answer it stays off until
 * the next reading. So it does no harm either when the same is told twice.
 */
final readonly class NoteIt
{
    public function __construct(private TraceSource $source, private Visits $visits, private SiteLayer $site)
    {
    }

    public function __invoke(OffSiteChange $change): OffSiteNoted
    {
        if ($change->isOffSite) {
            $this->visits->keepOffSite($change->activity);
        } else {
            try {
                $this->visits->noteActivities(array_values([...$this->source->all(Source::Activity)]));
            } catch (SourceUnavailable) {
                return new OffSiteNoted(false);
            }
        }

        return new OffSiteNoted($this->site->renewDue() !== null);
    }
}
