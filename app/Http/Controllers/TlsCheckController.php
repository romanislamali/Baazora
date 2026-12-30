<?php

namespace App\Http\Controllers;

use App\Tenancy\TenantResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Tells Caddy whether it may request a certificate for a host. Not publicly routed. */
class TlsCheckController extends Controller
{
    public function __invoke(Request $request, TenantResolver $resolver): Response
    {
        $host = TenantResolver::normalize($request->string('domain')->toString());

        $allowed = $host === TenantResolver::centralDomain()
            || $resolver->resolve($host)?->status->isServing();

        return response()->noContent($allowed ? 200 : 404);
    }
}
