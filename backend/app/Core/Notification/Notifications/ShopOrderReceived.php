<?php

namespace App\Core\Notification\Notifications;

use Illuminate\Notifications\Notification;

/** A visitor ordered on a product landing page (cash on delivery). */
class ShopOrderReceived extends Notification
{
    public function __construct(
        private readonly int $orderId,
        private readonly string $productName,
        private readonly int $quantity,
        private readonly ?string $city,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'shop_order_received',
            'order_id' => $this->orderId,
            'product_name' => $this->productName,
            'quantity' => $this->quantity,
            'city' => $this->city,
        ];
    }
}
