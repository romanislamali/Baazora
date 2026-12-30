<?php

namespace App\Enums;

enum TenantStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    /** Whether the storefront is reachable. Past-due stores get a grace period. */
    public function isServing(): bool
    {
        return in_array($this, [self::Trialing, self::Active, self::PastDue], true);
    }
}
