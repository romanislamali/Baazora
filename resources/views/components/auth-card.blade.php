@props(['title'])
<x-layouts::app :title="$title">
    <div class="mx-auto max-w-sm">
        <h1 class="mb-6 text-2xl font-semibold">{{ $title }}</h1>
        <x-status />
        {{ $slot }}
    </div>
</x-layouts::app>
