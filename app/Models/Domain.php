<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use App\Tenancy\TenantResolver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A merchant's own domain. It serves traffic only once ownership is verified.
 * Several tenants may claim a hostname, but only one can hold it verified.
 */
#[Fillable(['hostname'])]
#[Hidden(['verified_hostname'])]
class Domain extends Model
{
    use BelongsToTenant;

    protected static function booted(): void
    {
        static::creating(fn (Domain $domain) => $domain->verification_token = Str::random(40));

        $forgetHost = fn (Domain $domain) => TenantResolver::forget($domain->hostname);

        static::saved($forgetHost);
        static::deleted($forgetHost);
    }

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    /** @return Attribute<string, string> */
    protected function hostname(): Attribute
    {
        return Attribute::set(function (string $value): string {
            $value = TenantResolver::normalize($value);

            if ($this->exists) {
                throw new InvalidArgumentException('A hostname cannot be changed after it is added.');
            }

            if (! TenantResolver::isValidHostname($value)
                || str_ends_with('.'.$value, '.'.TenantResolver::centralDomain())) {
                throw new InvalidArgumentException("[{$value}] cannot be used as a custom domain.");
            }

            return $value;
        });
    }

    /** Name of the TXT record the merchant creates, with the token as its value. */
    public function challengeName(): string
    {
        return "_baazora-challenge.{$this->hostname}";
    }
}
