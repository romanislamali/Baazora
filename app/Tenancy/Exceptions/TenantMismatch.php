<?php

namespace App\Tenancy\Exceptions;

use LogicException;

class TenantMismatch extends LogicException
{
    public function __construct(string $model)
    {
        parent::__construct("[{$model}] does not belong to the current tenant.");
    }
}
