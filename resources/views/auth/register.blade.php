<x-auth-card title="Create an account">
    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf
        <x-field label="Name" name="name" :value="old('name')" autocomplete="name" required autofocus />
        <x-field label="Email" name="email" type="email" :value="old('email')" autocomplete="username" required />
        <x-field label="Password (at least 10 characters)" name="password" type="password" autocomplete="new-password" required />
        <x-field label="Confirm password" name="password_confirmation" type="password" autocomplete="new-password" required />
        <x-button>Create account</x-button>
    </form>
    <p class="mt-6 text-sm">Already registered? <a href="{{ route('login') }}" class="underline">Log in</a></p>
</x-auth-card>
