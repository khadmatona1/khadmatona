<?php

namespace App\Modules\Shop\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class ShopOrder extends Model
{
    public const STATUSES = ['new', 'no_answer', 'callback', 'confirmed', 'shipped', 'delivered', 'returned', 'cancelled'];

    protected $fillable = [
        'product', 'product_name', 'brand', 'unit_price', 'quantity', 'total',
        'full_name', 'phone', 'city', 'address', 'status', 'note',
        'call_attempts', 'handled_by', 'tracking',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'quantity' => 'integer',
            'total' => 'integer',
            'call_attempts' => 'integer',
            'tracking' => 'array',
        ];
    }
}
