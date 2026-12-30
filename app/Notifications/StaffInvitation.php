<?php

namespace App\Notifications;

use App\Tenancy\TenantContext;
use Illuminate\Notifications\Messages\MailMessage;

class StaffInvitation extends ResetStorePassword
{
    public function toMail(object $notifiable): MailMessage
    {
        $store = app(TenantContext::class)->tenant()->name;

        return (new MailMessage)
            ->subject("You have been added to {$store}")
            ->line("You now have a staff account at {$store}. Choose a password to start using it.")
            ->action('Set your password', $this->url)
            ->line($this->expiryLine().' After that, use "Forgot password" on the login page.');
    }
}
