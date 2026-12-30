{{-- Used by Laravel's built-in error pages. It must not assume there is a current tenant. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    @vite('resources/css/app.css')
</head>
<body class="flex min-h-screen items-center justify-center bg-gray-50 text-gray-900 antialiased">
    <main class="px-4 text-center">
        <p class="text-sm text-gray-600">@yield('code')</p>
        <h1 class="mt-1 text-2xl font-semibold">@yield('message')</h1>
    </main>
</body>
</html>
