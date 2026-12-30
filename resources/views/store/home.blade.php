@inject('tenancy', 'App\Tenancy\TenantContext')
<x-layouts::app>
    <h1 class="text-2xl font-semibold">{{ $tenancy->tenant()->name }}</h1>
</x-layouts::app>
