<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\Exceptions\MissingTenantContext;
use App\Tenancy\Exceptions\TenantMismatch;
use App\Tenancy\TenantCache;
use App\Tenancy\TenantRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ModelIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    private User $userA;

    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->a, $this->b] = Tenant::factory(2)->create()->all();
        $this->userA = $this->asTenant($this->a, fn () => User::factory()->create(['email' => 'same@example.com']));
        $this->userB = $this->asTenant($this->b, fn () => User::factory()->create(['email' => 'same@example.com']));
    }

    public function test_queries_only_see_the_current_tenant(): void
    {
        $this->asTenant($this->a, function () {
            $this->assertSame([$this->userA->id], User::pluck('id')->all());
            $this->assertNull(User::find($this->userB->id));
            $this->assertSame(0, User::whereKey($this->userB->id)->update(['name' => 'x']));
            $this->assertSame(0, User::whereKey($this->userB->id)->delete());
            // An OR must not escape the scope.
            $this->assertSame(1, User::where('id', 0)->orWhere('email', 'same@example.com')->count());
        });
    }

    public function test_reading_without_a_tenant_fails(): void
    {
        $this->expectException(MissingTenantContext::class);
        User::count();
    }

    public function test_writing_without_a_tenant_fails(): void
    {
        $this->expectException(MissingTenantContext::class);
        User::factory()->create();
    }

    public function test_updating_another_tenants_model_fails(): void
    {
        $this->expectException(TenantMismatch::class);
        $this->asTenant($this->a, fn () => $this->userB->update(['name' => 'x']));
    }

    public function test_deleting_another_tenants_model_fails(): void
    {
        $this->expectException(TenantMismatch::class);
        $this->asTenant($this->a, fn () => $this->userB->delete());
    }

    public function test_creating_for_another_tenant_fails(): void
    {
        $this->expectException(TenantMismatch::class);
        $this->asTenant($this->a, fn () => User::factory()->create(['tenant_id' => $this->b->id]));
    }

    public function test_moving_a_model_to_another_tenant_fails(): void
    {
        $this->expectException(TenantMismatch::class);
        $this->asTenant($this->a, fn () => $this->userA->forceFill(['tenant_id' => $this->b->id])->save());
    }

    public function test_validation_rules_are_scoped(): void
    {
        $this->asTenant($this->a, function () {
            $passes = fn ($rule, $value) => Validator::make(['v' => $value], ['v' => $rule])->passes();

            $this->assertTrue($passes(TenantRule::exists('users'), $this->userA->id));
            $this->assertFalse($passes(TenantRule::exists('users'), $this->userB->id));
            $this->assertFalse($passes(TenantRule::unique('users', 'email'), 'same@example.com'));

            $this->userA->delete();
            $this->assertTrue($passes(TenantRule::unique('users', 'email'), 'same@example.com'));
        });
    }

    public function test_cache_is_separate_per_tenant(): void
    {
        $this->asTenant($this->a, fn () => app(TenantCache::class)->put('k', 'a'));

        $this->assertNull($this->asTenant($this->b, fn () => app(TenantCache::class)->get('k')));
        $this->assertSame('a', $this->asTenant($this->a, fn () => app(TenantCache::class)->get('k')));
    }
}
