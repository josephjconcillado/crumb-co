<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** In-app message for drivers and administrators, optionally by email too. */
class StaffAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public $tries = 3;

    public function __construct(public string $kind, public string $title, public string $body, public string $link, public bool $mail = false) { $this->afterCommit(); }

    public function via($n): array { return $this->mail ? ['database', 'mail'] : ['database']; }
    /** In-app messages are written at once. Only email waits for the queue. */
    public function viaConnections(): array { return ['database' => 'sync', 'mail' => config('queue.default')]; }
    public function toArray($n): array { return ['kind' => $this->kind, 'title' => $this->title, 'body' => $this->body, 'link' => $this->link]; }
    public function toMail($n): MailMessage { return (new MailMessage)->subject($this->title)->greeting($this->title)->line($this->body)->action('Open', url($this->link)); }
}
