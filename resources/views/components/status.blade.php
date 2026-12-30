@if (session('status'))
    <p role="status" class="mb-4 rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-900">{{ session('status') }}</p>
@endif
