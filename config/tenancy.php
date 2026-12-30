<?php

return [

    // Tenants are served at <subdomain>.<central_domain>.
    'central_domain' => strtolower(env('CENTRAL_DOMAIN', 'baazora.localhost')),

    // Subdomains no tenant may register.
    'reserved_subdomains' => ['www', 'admin', 'api', 'app', 'mail', 'static', 'assets', 'status', 'support'],

    // Seconds to remember which tenant a host maps to, and that a host is unknown.
    'host_cache_ttl' => 300,
    'unknown_host_cache_ttl' => 30,

    // Requests per minute.
    'rate_limits' => [
        'per_ip' => 60,
        'per_tenant' => 3000,
        'per_staff' => 300,
        'sensitive' => 5, // Per IP and email address.
        'sensitive_per_ip' => 30,
    ],

];
