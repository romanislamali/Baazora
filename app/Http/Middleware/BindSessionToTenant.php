<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Discards a session cookie that was issued by a different store. */
class BindSessionToTenant
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();

        if ($session->has('tenant_id') && $session->get('tenant_id') !== $this->context->id()) {
            $session->invalidate();
            $session->regenerateToken();
        }

        $session->put('tenant_id', $this->context->id());

        return $next($request);
    }
}
