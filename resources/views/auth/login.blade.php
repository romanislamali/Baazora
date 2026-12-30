<x-auth-card title="Log in">
    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <x-field label="Email" name="email" type="email" :value="old('email')" autocomplete="username" required autofocus />
        <x-field label="Password" name="password" type="password" autocomplete="current-password" required />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1"> Keep me logged in</label>
        <x-button>Log in</x-button>
    </form>
    <p class="mt-6 text-sm">
        <a href="{{ route('password.request') }}" class="underline">Forgot password?</a> ·
        <a href="{{ route('register') }}" class="underline">Create an account</a>
    </p>
</x-auth-card>
