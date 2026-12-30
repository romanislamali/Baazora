@inject('tenancy', 'App\Tenancy\TenantContext')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $tenancy->tenant()->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased">
    <header class="border-b border-gray-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-4">
            <a href="{{ route('store.home') }}" class="font-semibold">{{ $tenancy->tenant()->name }}</a>
            <nav class="flex items-center gap-4 text-sm">
                {{ $nav ?? '' }}
                @auth
                    @can('access-admin')
                        <a href="{{ route('admin.dashboard') }}" class="hover:underline">Admin</a>
                    @else
                        <a href="{{ route('account') }}" class="hover:underline">Account</a>
                    @endcan
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="cursor-pointer hover:underline">Log out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="hover:underline">Log in</a>
                @endauth
            </nav>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-8">
        {{ $slot }}
    </main>
</body>
</html>
