<?php

namespace ProofAge\WordPress\Verification;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Tells a final unsuccessful verification status from one that is still in progress.
 *
 * Only declined, abandoned and expired end a verification without approval. Every other status,
 * resubmission_requested included (the person retakes an image on the same hosted page and a new
 * attempt is decided), is pending, and so is any status this version does not know.
 */
final class FinalFailure
{
    private const STATUSES = ['declined', 'abandoned', 'expired', 'failed'];

    public static function isFinal(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }
}
