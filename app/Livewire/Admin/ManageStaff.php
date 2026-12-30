<?php

namespace App\Livewire\Admin;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Tenancy\TenantRule;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::admin')]
#[Title('Staff')]
class ManageStaff extends Component
{
    /** The staff member being edited, or null when adding one. */
    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    /** @var list<string> */
    public array $permissions = [];

    /** Runs before every request, so removed owners lose access at once. */
    public function boot(): void
    {
        $this->authorize('manage-staff');
    }

    public function edit(int $id): void
    {
        $member = $this->findStaff($id);

        $this->resetValidation();
        $this->editingId = $member->id;
        $this->name = $member->name;
        $this->email = $member->email;
        $this->permissions = $member->permissions->map->value->all();
    }

    public function cancel(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            // An existing customer is not promoted: anyone could have registered that
            // address before its real owner, and would then gain admin access.
            'email' => $this->editingId ? [] : ['required', 'string', 'email', 'max:255', TenantRule::unique('users', 'email')],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(Permission::class)],
        ], ['email.unique' => 'That email already has an account in this store.']);

        $member = $this->editingId
            ? $this->findStaff($this->editingId)
            : new User(['email' => $data['email'], 'password' => Str::random(60)]);

        $member->forceFill([
            'name' => $data['name'],
            'role' => UserRole::Staff,
            'permissions' => $data['permissions'],
        ])->save();

        if ($member->wasRecentlyCreated) {
            $this->sendInvitation($member);
        } else {
            session()->now('status', "{$member->name} was updated.");
        }

        $this->reset();
    }

    public function invite(int $id): void
    {
        $this->sendInvitation($this->findStaff($id));
    }

    public function remove(int $id): void
    {
        $member = $this->findStaff($id);
        $member->delete();

        if ($this->editingId === $id) {
            $this->reset();
        }

        session()->now('status', "{$member->name} was removed.");
    }

    public function render(): View
    {
        return view('livewire.admin.manage-staff', [
            'staff' => User::where('role', UserRole::Staff)->orderBy('name')->get(),
            'allPermissions' => Permission::cases(),
        ]);
    }

    /** Never returns owners or customers, so they cannot be changed from here. */
    private function findStaff(int $id): User
    {
        return User::where('role', UserRole::Staff)->findOrFail($id);
    }

    private function sendInvitation(User $member): void
    {
        $status = Password::sendResetLink(
            ['email' => $member->email],
            fn (User $user, string $token) => $user->notify(new StaffInvitation($user, $token)),
        );

        session()->now('status', $status === Password::RESET_THROTTLED
            ? 'An invitation was just sent. Wait a minute before sending another.'
            : "An invitation was sent to {$member->email}.");
    }
}
