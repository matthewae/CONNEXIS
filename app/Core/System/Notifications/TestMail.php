<?php

namespace App\Core\System\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent at once instead of after the response, so that the server page can show why it failed.
 */
class TestMail extends Notification
{
    /**
     * @return list<string>
     */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)
            ->subject('Email uji dari CONNEXIS')
            ->greeting('Halo,')
            ->line('Email ini dikirim dari halaman Server. Bila Anda menerimanya, pengiriman email di hosting sudah berjalan.')
            ->line('Periksa juga apakah email ini masuk ke folder spam.')
            ->salutation('Salam, CONNEXIS');
    }
}
