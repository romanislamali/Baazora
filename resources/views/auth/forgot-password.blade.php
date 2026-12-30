<x-auth-card title="Reset your password">
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <x-field label="Email" name="email" type="email" :value="old('email')" autocomplete="username" required autofocus />
        <x-button>Send reset link</x-button>
    </form>
</x-auth-card>
