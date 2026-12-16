<?php

namespace App\Modules\Orders\Domain\Models;

use App\Models\User;
use App\Modules\Orders\Domain\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A COD order. items: [{label, qty, price_mad}], total_mad in dirhams.
 * attribution: {utm_*, fbclid, fbp, fbc, event_source_url, client_ip, user_agent, ctwa_clid, ad_id}.
 */
class ShopOrder extends Model
{
    use SoftDeletes;

    public const BRANDS = ['fertiman', 'biofert'];

    public const SOURCES = ['whatsapp', 'site', 'staff', 'other'];

    protected $table = 'shop_orders';

    protected $fillable = ['brand', 'source', 'status', 'customer_name', 'phone', 'city', 'address', 'items', 'total_mad',
        'notes', 'ameex_code', 'conversation_id', 'assigned_to', 'created_by', 'attribution', 'call_attempts'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'items' => 'array',
            'attribution' => 'array',
            'total_mad' => 'integer',
            'call_attempts' => 'integer',
            'status_changed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
