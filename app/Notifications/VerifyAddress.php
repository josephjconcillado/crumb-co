<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerifyAddress extends Notification implements ShouldQueue
{
    use Queueable;
    public function via($n): array { return ['mail']; }
    public function toMail($n): MailMessage { return (new MailMessage)->subject('Confirm your email')->greeting("Hello {$n->name}")->line('Confirm this address to finish setting up your account.')->action('Confirm my email', URL::temporarySignedRoute('verify', now()->addDays(3), ['id' => $n->id, 'hash' => sha1($n->email)])); }
}
