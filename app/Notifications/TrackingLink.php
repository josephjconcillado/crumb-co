<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TrackingLink extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public Order $order) {}
    public function via($n): array { return ['mail']; }
    public function toMail($n): MailMessage { return (new MailMessage)->subject("Track order {$this->order->number}")->greeting('Here is your tracking link')->line('Anyone with this link can see the delivery, so keep it to yourself.')->action('Track my order', $this->order->trackingUrl()); }
}
