<div class="grid gap-8 md:grid-cols-[1fr_20rem]">
    <section>
        <h1 class="mb-6 text-2xl font-semibold">Staff</h1>
        <x-status />
        <ul class="divide-y divide-gray-200 rounded-md border border-gray-200 bg-white">
            @forelse ($staff as $member)
                <li wire:key="staff-{{ $member->id }}" class="flex flex-wrap items-center justify-between gap-3 p-4">
                    <div>
                        <p class="font-medium">{{ $member->name }}</p>
                        <p class="text-sm text-gray-600">{{ $member->email }}</p>
                        <p class="text-sm text-gray-600">{{ $member->permissions->map->label()->join(', ') ?: 'No permissions' }}</p>
                    </div>
                    <div class="flex gap-3 text-sm">
                        <button type="button" wire:click="edit({{ $member->id }})" class="cursor-pointer underline">Edit</button>
                        @unless ($member->email_verified_at)
                            <button type="button" wire:click="invite({{ $member->id }})" class="cursor-pointer underline">Resend invitation</button>
                        @endunless
                        <button type="button" wire:click="remove({{ $member->id }})" wire:confirm="Remove {{ $member->name }}? They will lose access immediately." class="cursor-pointer text-red-700 underline">Remove</button>
                    </div>
                </li>
            @empty
                <li class="p-4 text-gray-600">No staff yet.</li>
            @endforelse
        </ul>
    </section>

    <form wire:submit="save" class="space-y-4 self-start rounded-md border border-gray-200 bg-white p-4">
        <h2 class="font-semibold">{{ $editingId ? 'Edit staff member' : 'Add staff member' }}</h2>
        <x-field label="Name" name="name" wire:model="name" required />
        <x-field label="Email" name="email" type="email" wire:model="email" :disabled="(bool) $editingId" required />
        <fieldset>
            <legend class="mb-1 text-sm font-medium">Can manage</legend>
            @foreach ($allPermissions as $permission)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="permissions" value="{{ $permission->value }}"> {{ $permission->label() }}
                </label>
            @endforeach
        </fieldset>
        <div class="flex items-center gap-3">
            <x-button wire:loading.attr="disabled">{{ $editingId ? 'Save' : 'Send invitation' }}</x-button>
            @if ($editingId)
                <button type="button" wire:click="cancel" class="cursor-pointer text-sm underline">Cancel</button>
            @endif
        </div>
    </form>
</div>
