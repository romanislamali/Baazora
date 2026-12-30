<x-auth-card title="Choose a password">
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field label="Email" name="email" type="email" :value="old('email', $email)" autocomplete="username" required />
        <x-field label="New password (at least 10 characters)" name="password" type="password" autocomplete="new-password" required autofocus />
        <x-field label="Confirm password" name="password_confirmation" type="password" autocomplete="new-password" required />
        <x-button>Save password</x-button>
    </form>
</x-auth-card>
