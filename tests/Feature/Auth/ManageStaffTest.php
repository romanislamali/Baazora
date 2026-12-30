<?php

namespace Tests\Feature\Auth;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Livewire\Admin\ManageStaff;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ManageStaffTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->tenant = Tenant::factory()->create();
        app(TenantContext::class)->set($this->tenant);
        $this->owner = User::factory()->create(['role' => UserRole::Owner]);
    }

    /** @param list<Permission> $permissions */
    private function staff(array $permissions = []): User
    {
        return User::factory()->create(['role' => UserRole::Staff, 'permissions' => $permissions]);
    }

    public function test_an_owner_can_invite_staff(): void
    {
        Livewire::actingAs($this->owner)->test(ManageStaff::class)
            ->set(['name' => 'Sam', 'email' => 'Sam@example.com', 'permissions' => ['orders']])
            ->call('save')->assertHasNoErrors()->assertSee('sam@example.com');

        $member = User::where('email', 'sam@example.com')->sole();
        $this->assertSame(UserRole::Staff, $member->role);
        $this->assertTrue($member->hasPermission(Permission::Orders));
        $this->assertFalse($member->hasPermission(Permission::Refunds));
        Notification::assertSentTo($member, StaffInvitation::class);
    }

    public function test_existing_customers_are_not_promoted(): void
    {
        $customer = User::factory()->create(['email' => 'sam@example.com']);

        Livewire::actingAs($this->owner)->test(ManageStaff::class)
            ->set(['name' => 'Sam', 'email' => 'sam@example.com'])
            ->call('save')->assertHasErrors('email');

        $this->assertSame(UserRole::Customer, $customer->fresh()->role);
    }

    public function test_unknown_permissions_are_rejected(): void
    {
        Livewire::actingAs($this->owner)->test(ManageStaff::class)
            ->set(['name' => 'Sam', 'email' => 'sam@example.com', 'permissions' => ['staff']])
            ->call('save')->assertHasErrors('permissions.0');
    }

    public function test_an_owner_can_edit_and_remove_staff(): void
    {
        $member = $this->staff([Permission::Orders]);

        $component = Livewire::actingAs($this->owner)->test(ManageStaff::class)
            ->call('edit', $member->id)->assertSet('permissions', ['orders'])
            ->set('permissions', ['pages'])->call('save')->assertHasNoErrors();
        $this->assertEquals([Permission::Pages], $member->fresh()->permissions->all());

        $component->call('remove', $member->id);
        $this->assertNull($member->fresh());
    }

    public function test_owners_and_other_stores_staff_are_out_of_reach(): void
    {
        $other = $this->asTenant(Tenant::factory()->create(), fn () => $this->staff());

        foreach ([$this->owner->id, $other->id] as $id) {
            foreach (['edit', 'invite', 'remove'] as $action) {
                Livewire::actingAs($this->owner)->test(ManageStaff::class)->call($action, $id)->assertNotFound();
            }
        }

        $this->assertNotNull($this->owner->fresh());
        $this->assertNotNull(User::withoutTenancy()->find($other->id));
    }

    public function test_only_owners_can_manage_staff(): void
    {
        $member = $this->staff(Permission::cases());

        $this->actingAs($member)->get($this->storeUrl($this->tenant, '/admin/staff'))->assertForbidden();
        Livewire::actingAs($member)->test(ManageStaff::class)->assertForbidden();
    }

    public function test_losing_the_owner_role_stops_an_open_screen(): void
    {
        $component = Livewire::actingAs($this->owner)->test(ManageStaff::class);
        $this->owner->forceFill(['role' => UserRole::Staff])->save();

        $component->call('save')->assertForbidden();
    }

    public function test_gates_follow_staff_permissions(): void
    {
        $member = $this->staff([Permission::Orders]);

        $this->assertTrue(Gate::forUser($member)->allows('manage-orders'));
        $this->assertFalse(Gate::forUser($member)->allows('manage-refunds'));
        $this->assertTrue(Gate::forUser($this->owner)->allows('manage-refunds'));
        $this->assertFalse(Gate::forUser(User::factory()->create())->allows('manage-orders'));
    }
}
