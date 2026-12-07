<?php

declare(strict_types=1);

namespace App\Domain\Findings;

/**
 * A rule that says which observation its answer rests on.
 *
 * What lets a finding say when it was last seen. `last_seen_at` cannot: the hourly sweep re-runs
 * every rule against whatever is already stored, so it moves whether or not the site has said
 * anything since. After updating a site, the question is whether it has reported again and still
 * matched, and only the time of the report answers that.
 *
 * Optional, but required of every security rule - `RuleCategoryTest` holds that.
 */
interface ObservedFrom
{
    /**
     * One of the {@see EvidenceSource} constants.
     */
    public function observedFrom(): string;
}
