<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\VerifyDomain;
use App\Models\Domain;
use App\Models\Tenant;
use App\Tenancy\DnsTxtLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, list<string>> $records */
    private function fakeDns(array $records): void
    {
        $this->mock(DnsTxtLookup::class)->shouldReceive('values')
            ->andReturnUsing(fn (string $name) => $records[$name] ?? []);
    }

    private function claim(Tenant $tenant, string $hostname): Domain
    {
        return $this->asTenant($tenant, fn () => $tenant->domains()->create(['hostname' => $hostname]));
    }

    public function test_a_domain_is_verified_by_its_own_token_only(): void
    {
        [$owner, $squatter] = Tenant::factory(2)->create()->all();
        $squatted = $this->claim($squatter, 'shop.example.com');
        $owned = $this->claim($owner, 'Shop.Example.com.');
        $this->fakeDns(['_baazora-challenge.shop.example.com' => [$owned->verification_token]]);

        $this->asTenant($squatter, fn () => VerifyDomain::dispatchSync($squatted));
        $this->asTenant($owner, fn () => VerifyDomain::dispatchSync($owned));

        $this->assertNull(Domain::withoutTenancy()->find($squatted->id)->verified_at);
        $this->assertNotNull(Domain::withoutTenancy()->find($owned->id)->verified_at);
    }

    public function test_only_one_tenant_can_hold_a_verified_domain(): void
    {
        [$first, $second] = Tenant::factory(2)->create()->all();
        $one = $this->claim($first, 'shop.example.com');
        $two = $this->claim($second, 'shop.example.com');
        $this->fakeDns(['_baazora-challenge.shop.example.com' => [$one->verification_token, $two->verification_token]]);

        $this->asTenant($first, fn () => VerifyDomain::dispatchSync($one));
        $this->asTenant($second, fn () => VerifyDomain::dispatchSync($two));

        $this->assertSame([$one->id], Domain::withoutTenancy()->whereNotNull('verified_at')->pluck('id')->all());
    }

    #[DataProvider('invalidHostnames')]
    public function test_invalid_custom_domains_are_rejected(string $hostname): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Domain(['hostname' => $hostname]);
    }

    /** @return list<array{string}> */
    public static function invalidHostnames(): array
    {
        return [[''], ['localhost'], ['10.0.0.1'], ['bad host.com'], ['baazora.test'], ['other.baazora.test']];
    }

    #[DataProvider('invalidSubdomains')]
    public function test_invalid_subdomains_are_rejected(string $subdomain): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Tenant(['subdomain' => $subdomain]);
    }

    /** @return list<array{string}> */
    public static function invalidSubdomains(): array
    {
        return [[''], ['Admin'], ['a.b'], ['-a'], ['a_b'], ["ab\n.x"]];
    }
}
