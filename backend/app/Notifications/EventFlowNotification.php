<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class EventFlowNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public string $id;

    public function __construct(
        public string $kind,
        public string $title,
        public string $message,
        public string $url,
        public ?string $eventId = null,
        public ?string $registrationId = null,
    ) {
        $this->id = (string) Str::uuid();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'event_id' => $this->eventId,
            'registration_id' => $this->registrationId,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting('Hola')
            ->line($this->message)
            ->action('Ver en EventFlow', $this->url)
            ->salutation('Equipo EventFlow');
    }
}
