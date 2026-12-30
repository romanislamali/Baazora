<?php

namespace App\Tenancy\Passwords;

use App\Tenancy\TenantContext;
use Illuminate\Auth\Passwords\DatabaseTokenRepository;
use Illuminate\Database\Query\Builder;

/** Keeps password reset tokens separate for each store. */
class TenantTokenRepository extends DatabaseTokenRepository
{
    protected function getTable(): Builder
    {
        return parent::getTable()->where('tenant_id', app(TenantContext::class)->id());
    }

    protected function getPayload($email, #[\SensitiveParameter] $token): array
    {
        return ['tenant_id' => app(TenantContext::class)->id(), ...parent::getPayload($email, $token)];
    }
}
