<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $locale = $notifiable->locale ?? 'id';
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject(__('AVOS: set your password', [], $locale))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name], $locale))
            ->line(__('Use the button below to set a new AVOS password. The link is valid for 60 minutes.', [], $locale))
            ->action(__('Set password', [], $locale), $url)
            ->line(__('If you did not request this, you can ignore this email.', [], $locale));
    }
}
