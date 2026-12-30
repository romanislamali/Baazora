<?php

namespace App\Tenancy\Exceptions;

use LogicException;

class MissingTenantContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('Tenant-owned data was accessed without a current tenant.');
    }
}
