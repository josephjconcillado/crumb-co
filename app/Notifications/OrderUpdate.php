<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    /** event => [title, message, send email] */
    const COPY = [
        'received' => ['We have your order', 'Your cookies are on our list. We will tell you when they go in the oven.', true],
        'baking' => ['Your cookies are in the oven', 'Your batch is baking now.', false],
        'ready' => ['Your box is packed', 'Your order is ready and waiting for its driver.', false],
        'driver_assigned' => ['Your driver is set', 'A driver will collect your box from the bakery.', false],
        'picked_up' => ['Your driver has your cookies', 'You can follow the drive on your tracking page.', true],
        'arriving' => ['Your driver is nearly there', 'Have your delivery PIN ready.', false],
        'delivered' => ['Your cookies have arrived', 'Enjoy them today, or freeze a few for later.', true],
        'cancelled' => ['Your order was cancelled', 'If you paid by card, any refund goes back to the same card.', true],
        'refunded' => ['Your refund is on its way', 'Banks usually take 5 to 10 days to show it.', true],
    ];

    public $tries = 3;

    public function __construct(public Order $order, public string $event) { $this->afterCommit(); }

    /** In-app messages are written at once. Only email waits for the queue. */
    public function viaConnections(): array { return ['database' => 'sync', 'mail' => config('queue.default')]; }

    public function via($notifiable): array
    {
        $mail = self::COPY[$this->event][2] ? ['mail'] : [];
        return $notifiable instanceof \App\Models\User ? array_merge(['database'], $mail) : $mail;
    }

    public function toArray($n): array { return ['kind' => $this->event, 'title' => self::COPY[$this->event][0], 'body' => "{$this->order->number}. ".self::COPY[$this->event][1], 'link' => "/track/{$this->order->number}?t={$this->order->tracking_token}"]; }

    public function toMail($n): MailMessage
    {
        return (new MailMessage)->subject(self::COPY[$this->event][0].' ('.$this->order->number.')')->view('mail.order', ['order' => $this->order->loadMissing('items.contents.product', 'gift'), 'event' => $this->event, 'title' => self::COPY[$this->event][0], 'body' => self::COPY[$this->event][1]]);
    }
}
