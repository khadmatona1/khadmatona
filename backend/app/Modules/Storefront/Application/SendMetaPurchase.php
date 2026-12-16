<?php

namespace App\Modules\Storefront\Application;

use App\Modules\Orders\Domain\Enums\OrderStatus;
use App\Modules\Orders\Domain\Events\ShopOrderStatusChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Sends the Meta Purchase when an order reaches the configured status
 * (storefront.meta.purchase_on: "confirme" by default, or "livre"). An order
 * that skips straight past it (e.g. confirme -> livre with purchase_on=livre,
 * or nouveau -> envoye) still sends once: any status at or after the trigger.
 */
class SendMetaPurchase implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private readonly MetaConversionsApi $meta) {}

    public function handle(ShopOrderStatusChanged $event): void
    {
        $trigger = config('storefront.meta.purchase_on') === 'livre'
            ? [OrderStatus::Livre]
            : [OrderStatus::Confirme, OrderStatus::Envoye, OrderStatus::Livre];

        if (in_array($event->to, $trigger, true)) {
            $this->meta->sendPurchase($event->order->fresh() ?? $event->order);
        }
    }
}
