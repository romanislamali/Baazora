<?php

namespace App\Models;

use App\Enums\TenantStatus;
use App\Tenancy\TenantResolver;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

#[Fillable(['name', 'subdomain', 'config'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'trialing'];

    protected static function booted(): void
    {
        $forgetHosts = function (Tenant $tenant): void {
            foreach (array_unique([$tenant->getOriginal('subdomain'), $tenant->subdomain]) as $subdomain) {
                if ($subdomain !== null) {
                    TenantResolver::forget($subdomain.'.'.TenantResolver::centralDomain());
                }
            }
        };

        static::updated($forgetHosts);
        static::created($forgetHosts);
        static::deleted($forgetHosts);
    }

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'config' => 'array',
        ];
    }

    /** @return Attribute<string, string> */
    protected function subdomain(): Attribute
    {
        return Attribute::set(function (string $value): string {
            $value = strtolower(trim($value));

            if (! preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $value)
                || in_array($value, config('tenancy.reserved_subdomains'), true)) {
                throw new InvalidArgumentException("[{$value}] cannot be used as a subdomain.");
            }

            return $value;
        });
    }

    /** @return HasMany<Domain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }
}
