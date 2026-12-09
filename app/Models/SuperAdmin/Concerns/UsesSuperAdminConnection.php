<?php

namespace App\Models\SuperAdmin\Concerns;

trait UsesSuperAdminConnection
{
    public function getConnectionName(): ?string
    {
        return config('superadmin.connection') ?: parent::getConnectionName();
    }
}
