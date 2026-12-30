<x-layouts::admin title="Admin">
    <h1 class="mb-4 text-2xl font-semibold">Admin</h1>
    <p>Logged in as {{ auth()->user()->name }} ({{ auth()->user()->role->value }}).</p>
</x-layouts::admin>
