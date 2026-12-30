<?php

namespace App\Notifications;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Encrypted on the queue because the link lets its holder set the password. */
class ResetStorePassword extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    // Built now: a queue worker does not know which host the store was visited on.
    protected string $url;

    public function __construct(User $user, #[\SensitiveParameter] string $token)
    {
        $this->url = route('password.reset', ['token' => $token, 'email' => $user->email]);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $store = app(TenantContext::class)->tenant()->name;

        return (new MailMessage)
            ->subject("Reset your {$store} password")
            ->line("We received a request to reset the password for your {$store} account.")
            ->action('Reset password', $this->url)
            ->line($this->expiryLine())
            ->line('If you did not request this, you can ignore this email.');
    }

    protected function expiryLine(): string
    {
        return 'This link expires in '.config('auth.passwords.users.expire').' minutes.';
    }
}
