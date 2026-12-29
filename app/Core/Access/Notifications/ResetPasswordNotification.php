<?php

namespace App\Core\Access\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent after the response, because the hosting has no queue worker and a visitor must not be able
 * to tell from the waiting time whether an address is registered.
 */
class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] string $token)
    {
        parent::__construct($token);

        $this->onConnection('deferred');
    }

    protected function buildMailMessage($url): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Atur ulang kata sandi CONNEXIS')
            ->greeting('Halo,')
            ->line('Ada permintaan untuk mengatur ulang kata sandi akun CONNEXIS Anda.')
            ->action('Atur ulang kata sandi', $url)
            ->line("Tautan ini berlaku {$minutes} menit.")
            ->line('Abaikan email ini jika Anda tidak memintanya. Kata sandi Anda tetap sama.')
            ->salutation('Salam, CONNEXIS');
    }
}
