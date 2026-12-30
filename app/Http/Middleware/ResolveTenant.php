<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use App\Tenancy\TenantResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(private TenantResolver $resolver, private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->resolver->resolve($request->getHost());

        abort_if($tenant === null, 404);
        abort_unless($tenant->status->isServing(), 503, 'This store is currently unavailable.');

        $this->context->set($tenant);

        return $next($request);
    }
}
