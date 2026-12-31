<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderPlacedNotification extends Notification
{
    use Queueable;

    public function __construct(private Order $order)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'New order placed',
            'message' => $this->order->user->name . ' placed order #' . $this->order->id,
            'order_id' => $this->order->id,
            'customer_name' => $this->order->user->name,
            'total' => (float) $this->order->total,
        ];
    }
}
