<?php

namespace Tests\Feature\Tenancy;

use App\Enums\TenantStatus;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HttpTenancyTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->a, $this->b] = Tenant::factory(2)->create()->all();
    }

    private function addDomain(Tenant $tenant, string $hostname, bool $verified): Domain
    {
        return $this->asTenant($tenant, function () use ($tenant, $hostname, $verified) {
            $domain = $tenant->domains()->create(['hostname' => $hostname]);
            $domain->forceFill(['verified_at' => $verified ? now() : null])->save();

            return $domain;
        });
    }

    public function test_each_host_gets_its_own_store(): void
    {
        $this->addDomain($this->b, 'shop.example.com', verified: true);

        $this->get($this->storeUrl($this->a))->assertOk()->assertSee($this->a->name);
        $this->get($this->storeUrl($this->b))->assertOk()->assertSee($this->b->name);
        $this->get('http://SHOP.example.com/')->assertOk()->assertSee($this->b->name);
        $this->get('http://baazora.test/')->assertOk()->assertSee('Baazora');
    }

    public function test_unknown_and_unverified_hosts_are_not_found(): void
    {
        $this->addDomain($this->a, 'unverified.example.com', verified: false);

        $this->get('http://nobody.baazora.test/')->assertNotFound();
        $this->get('http://unverified.example.com/')->assertNotFound();
        $this->get("http://x.{$this->a->subdomain}.baazora.test/")->assertNotFound();
        $this->get('http://127.0.0.1/')->assertNotFound();
    }

    public function test_health_check_needs_no_tenant(): void
    {
        $this->get('http://127.0.0.1/up')->assertOk();
    }

    public function test_forwarded_host_header_is_not_trusted(): void
    {
        $this->get($this->storeUrl($this->a), ['X-Forwarded-Host' => "{$this->b->subdomain}.baazora.test"])
            ->assertSee($this->a->name);
    }

    public function test_host_changes_take_effect_despite_the_cache(): void
    {
        $this->get('http://shop.example.com/')->assertNotFound();
        $domain = $this->addDomain($this->a, 'shop.example.com', verified: true);
        $this->get('http://shop.example.com/')->assertOk();
        $this->asTenant($this->a, fn () => $domain->delete());
        $this->get('http://shop.example.com/')->assertNotFound();

        $old = $this->storeUrl($this->a);
        $this->get($old)->assertOk();
        $this->a->update(['subdomain' => 'renamed']);
        $this->get($old)->assertNotFound();
        $this->get('http://renamed.baazora.test/')->assertOk();
    }

    public function test_suspension_is_immediate(): void
    {
        $this->get($this->storeUrl($this->a))->assertOk();
        $this->a->forceFill(['status' => TenantStatus::Suspended])->save();
        $this->get($this->storeUrl($this->a))->assertServiceUnavailable();
    }

    public function test_route_model_binding_cannot_reach_another_tenant(): void
    {
        Route::middleware('tenant')->get('/_test/users/{user}', fn (User $user) => $user->id);
        $user = $this->asTenant($this->b, fn () => User::factory()->create());

        $this->get($this->storeUrl($this->b, "/_test/users/{$user->id}"))->assertOk();
        $this->get($this->storeUrl($this->a, "/_test/users/{$user->id}"))->assertNotFound();
    }

    public function test_a_session_is_useless_on_another_store(): void
    {
        Route::middleware('tenant')->get('/_test/session', fn () => [
            'user' => Auth::id(),
            'cart' => session('cart'),
        ]);
        $user = $this->asTenant($this->a, fn () => User::factory()->create());
        $session = [
            'tenant_id' => $this->a->id,
            'cart' => 'a-cart',
            Auth::guard('web')->getName() => $user->id,
        ];

        $this->withSession($session)->get($this->storeUrl($this->a, '/_test/session'))
            ->assertExactJson(['user' => $user->id, 'cart' => 'a-cart']);

        Auth::forgetGuards();

        $this->withSession($session)->get($this->storeUrl($this->b, '/_test/session'))
            ->assertExactJson(['user' => null, 'cart' => null]);
    }

    public function test_rate_limits_are_counted_per_store(): void
    {
        config(['tenancy.rate_limits.per_ip' => 2]);

        $this->get($this->storeUrl($this->a))->assertOk();
        $this->get($this->storeUrl($this->a))->assertOk();
        $this->get($this->storeUrl($this->a))->assertTooManyRequests();
        $this->get($this->storeUrl($this->b))->assertOk();
    }

    public function test_a_store_has_a_total_limit_across_visitors(): void
    {
        config(['tenancy.rate_limits.per_tenant' => 2]);
        $from = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->get($this->storeUrl($this->a));

        $from('10.0.0.1')->assertOk();
        $from('10.0.0.2')->assertOk();
        $from('10.0.0.3')->assertTooManyRequests();
    }

    public function test_certificates_are_only_allowed_for_live_hosts(): void
    {
        $this->addDomain($this->a, 'shop.example.com', verified: true);
        $this->addDomain($this->a, 'unverified.example.com', verified: false);
        $check = fn (string $host) => $this->get('http://127.0.0.1/internal/tls-check?domain='.$host);

        $check('baazora.test')->assertOk();
        $check("{$this->a->subdomain}.baazora.test")->assertOk();
        $check('shop.example.com')->assertOk();
        $check('unverified.example.com')->assertNotFound();
        $check('random.example.com')->assertNotFound();
        $check('')->assertNotFound();

        $this->a->forceFill(['status' => TenantStatus::Cancelled])->save();
        $check('shop.example.com')->assertNotFound();
    }
}
