<?php

namespace App\Services\Tenancy;

use App\Models\Membership;
use App\Models\Organization;

/**
 * Holds the server-verified organization and membership for the active request.
 */
final class TenantContext
{
    private ?Organization $organization = null;

    private ?Membership $membership = null;

    public function set(Organization $organization, Membership $membership): void
    {
        $this->organization = $organization;
        $this->membership = $membership;
    }

    public function organization(): Organization
    {
        return $this->organization;
    }

    public function membership(): Membership
    {
        return $this->membership;
    }

    public function isResolved(): bool
    {
        return $this->organization !== null && $this->membership !== null;
    }
}
