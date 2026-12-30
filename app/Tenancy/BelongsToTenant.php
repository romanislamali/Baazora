<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Tenancy\Exceptions\TenantMismatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Required on every model whose table has a tenant_id.
 *
 * Bulk writes (insert, upsert) and DB::table() skip both the scope and the
 * guards below, so they must set or filter tenant_id themselves.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $model->tenant_id ??= app(TenantContext::class)->id();
        });

        // Saving or deleting a loaded model does not go through the global scope.
        $guard = function (Model $model): void {
            $current = app(TenantContext::class)->id();
            $owner = $model->exists ? $model->getOriginal('tenant_id') : $model->tenant_id;

            if ((int) $owner !== $current || (int) $model->tenant_id !== $current) {
                throw new TenantMismatch($model::class);
            }
        };

        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    /** Deliberately query across tenants. Platform-level code only. */
    public static function withoutTenancy(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
