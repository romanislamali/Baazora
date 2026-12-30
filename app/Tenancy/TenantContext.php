<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Tenancy\Exceptions\MissingTenantContext;
use Illuminate\Foundation\Bus\PendingDispatch;

/** Holds the tenant for the current request, job or command. */
class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function current(): ?Tenant
    {
        return $this->tenant;
    }

    /** @throws MissingTenantContext */
    public function tenant(): Tenant
    {
        return $this->tenant ?? throw new MissingTenantContext;
    }

    /** @throws MissingTenantContext */
    public function id(): int
    {
        return $this->tenant()->id;
    }

    /**
     * Run a callback as the given tenant, then restore the previous one.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            $result = $callback();

            // Job::dispatch() only queues when its return value is destroyed.
            // Do that here, or the job would be queued without this tenant.
            if ($result instanceof PendingDispatch) {
                $result = null;
            }

            return $result;
        } finally {
            $this->tenant = $previous;
        }
    }
}
