<x-layouts::app :title="$title ?? 'Admin'">
    @can('manage-staff')
        <x-slot:nav>
            <a href="{{ route('admin.staff') }}" class="hover:underline">Staff</a>
        </x-slot:nav>
    @endcan

    {{ $slot }}
</x-layouts::app>
