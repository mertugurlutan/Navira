<?php

namespace App\Models;

use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase;

    // tenants tablosundaki gerçek sütunlar (diğerleri data json alanına gider)
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'status', 'plan', 'trial_ends_at', 'max_drivers', 'max_users', 'timezone', 'data_retention_months'];
    }

    public function isActive(): bool
    {
        if ($this->status === 'active') {
            return true;
        }

        return $this->status === 'trial'
            && (!$this->trial_ends_at || now()->lessThanOrEqualTo($this->trial_ends_at));
    }
}
