<?php

namespace Tests;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests do not need built CSS and JavaScript.
        $this->withoutVite();
    }

    /** Run a callback as the given tenant. */
    protected function asTenant(Tenant $tenant, callable $callback): mixed
    {
        return app(TenantContext::class)->run($tenant, $callback);
    }

    protected function storeUrl(Tenant $tenant, string $path = '/'): string
    {
        return "http://{$tenant->subdomain}.".config('tenancy.central_domain').$path;
    }
}
