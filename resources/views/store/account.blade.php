<x-layouts::app title="Account">
    <h1 class="mb-4 text-2xl font-semibold">Your account</h1>
    <p>{{ auth()->user()->name }}</p>
    <p class="text-gray-600">{{ auth()->user()->email }}</p>
</x-layouts::app>
