<?php

namespace App\Tenancy;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;

/** Maps a request host to a tenant. */
class TenantResolver
{
    private const UNKNOWN = 0;

    public function resolve(string $host): ?Tenant
    {
        $host = self::normalize($host);

        if ($host === self::centralDomain() || ! self::isValidHostname($host)) {
            return null;
        }

        $id = Cache::get(self::cacheKey($host));

        if ($id === null) {
            $id = $this->lookup($host) ?? self::UNKNOWN;
            Cache::put(self::cacheKey($host), $id, config(
                $id === self::UNKNOWN ? 'tenancy.unknown_host_cache_ttl' : 'tenancy.host_cache_ttl'
            ));
        }

        // Only the ID is cached, so a suspension takes effect immediately.
        return (int) $id === self::UNKNOWN ? null : Tenant::find($id);
    }

    public static function forget(?string $host): void
    {
        if ($host !== null) {
            Cache::forget(self::cacheKey(self::normalize($host)));
        }
    }

    public static function normalize(string $host): string
    {
        return rtrim(strtolower(trim($host)), '.');
    }

    public static function centralDomain(): string
    {
        return config('tenancy.central_domain');
    }

    public static function isValidHostname(string $host): bool
    {
        return strlen($host) <= 253
            && str_contains($host, '.')
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
    }

    private function lookup(string $host): ?int
    {
        $suffix = '.'.self::centralDomain();

        if (str_ends_with($host, $suffix)) {
            return Tenant::where('subdomain', substr($host, 0, -strlen($suffix)))->value('id');
        }

        return Domain::withoutTenancy()->where('verified_hostname', $host)->value('tenant_id');
    }

    private static function cacheKey(string $host): string
    {
        return "tenant-host:{$host}";
    }
}
