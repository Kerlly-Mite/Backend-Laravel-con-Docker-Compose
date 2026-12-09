<?php

namespace App\Tenancy;

use App\Models\Tenant;

/**
 * Contexto del tenant actual. Singleton del Service Container: lo puebla el
 * middleware ResolveTenant y lo lee el scope global BelongsToTenant.
 */
class TenantManager
{
    private ?Tenant $tenant = null;

    public function setTenant(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function forget(): void
    {
        $this->tenant = null;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }
}
