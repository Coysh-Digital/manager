<?php

declare(strict_types=1);

namespace App\Domain\Findings;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Where a rule gets its answer from, and when that was last heard.
 */
final class EvidenceSource
{
    public const INVENTORY = 'inventory';

    public const UPDATES = 'updates';

    public const RUNTIME = 'runtime';

    public const LOGINS = 'logins';

    public const PROBE = 'probe';

    public const CERTIFICATE = 'certificate';

    /**
     * When the observation this evaluation is reading was made.
     *
     * Read off the snapshot rather than queried again, so the time stored on a finding is always that
     * of the report the rule actually saw - not of one that arrived a moment later.
     */
    public static function observedAt(Snapshot $snapshot, string $source): ?Carbon
    {
        return match ($source) {
            self::INVENTORY => $snapshot->inventory?->received_at,
            self::UPDATES => $snapshot->updates?->received_at,
            self::RUNTIME => $snapshot->runtime?->received_at,
            self::LOGINS => $snapshot->logins?->received_at,
            self::PROBE => $snapshot->probe?->probed_at,
            self::CERTIFICATE => $snapshot->site->certificate_checked_at,
            default => throw new InvalidArgumentException("Unknown evidence source [{$source}]."),
        };
    }
}
