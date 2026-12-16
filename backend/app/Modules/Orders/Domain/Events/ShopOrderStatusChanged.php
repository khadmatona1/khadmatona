<?php

namespace App\Modules\Orders\Domain\Events;

use App\Models\User;
use App\Modules\Orders\Domain\Enums\OrderStatus;
use App\Modules\Orders\Domain\Models\ShopOrder;
use Illuminate\Foundation\Events\Dispatchable;

/** An order moved in the pipeline (listeners: Meta CAPI Purchase on confirme/livre). $user is null for the bot. */
class ShopOrderStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly ShopOrder $order,
        public readonly ?OrderStatus $from,
        public readonly OrderStatus $to,
        public readonly ?User $user = null,
    ) {}
}
