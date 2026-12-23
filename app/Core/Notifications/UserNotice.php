<?php

namespace App\Core\Notifications;

use App\Core\Settings\Settings;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A message for one employee, shown in the application and optionally sent by email.
 *
 * Send it after the database transaction. Email leaves after the response, because the hosting has no
 * queue worker. Keep amounts and personal data out of the text: email is not a protected place.
 */
class UserNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $path  page to open, without the domain
     */
    public function __construct(
        public readonly string $title,
        public readonly string $message,
        public readonly string $path,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return app(Settings::class)->get('notifications.email') ? ['database', 'mail'] : ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync', 'mail' => 'deferred'];
    }

    public function databaseType(): string
    {
        return 'notice';
    }

    /**
     * @return array{title: string, message: string, path: string}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'message' => $this->message, 'path' => $this->path];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting("Halo {$notifiable->name},")
            ->line("{$this->title}.")
            ->line($this->message)
            ->action('Buka di CONNEXIS', url($this->path))
            ->salutation('Salam, CONNEXIS');
    }
}
