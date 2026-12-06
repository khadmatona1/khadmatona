<?php

namespace App\Modules\Finance\Domain\Models;

use App\Core\ActivityLog\Concerns\LogsAllChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expense extends Model
{
    use LogsAllChanges, SoftDeletes;

    protected $table = 'finance_expenses';

    protected $fillable = [
        'reference', 'scope', 'property_id', 'contract_type', 'category_id', 'paid_by', 'paid_on', 'label', 'amount',
        'payment_method', 'funding_source', 'charged_to', 'rebillable', 'rebill_status', 'status',
        'validated_by', 'validated_at', 'receipt_path', 'receipt_name', 'receipt_mime', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'property_id' => 'integer', 'category_id' => 'integer', 'paid_by' => 'integer', 'amount' => 'integer',
            'rebillable' => 'boolean', 'paid_on' => 'date:Y-m-d', 'validated_at' => 'datetime', 'created_by' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    /** Rows that count in every total: everything not rejected. */
    public function scopeCounted($query)
    {
        return $query->where('status', '!=', 'rejected');
    }
}
