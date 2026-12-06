<?php

namespace App\Modules\Finance\Domain\Models;

use App\Core\ActivityLog\Concerns\LogsAllChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Advance extends Model
{
    use LogsAllChanges, SoftDeletes;

    protected $table = 'finance_advances';

    protected $fillable = ['reference', 'type', 'user_id', 'counterparty_id', 'amount', 'occurred_on', 'payment_method', 'status', 'validated_by', 'validated_at', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'counterparty_id' => 'integer', 'amount' => 'integer', 'occurred_on' => 'date:Y-m-d', 'validated_at' => 'datetime', 'created_by' => 'integer'];
    }

    public function scopeCounted($query)
    {
        return $query->where('status', '!=', 'rejected');
    }
}
