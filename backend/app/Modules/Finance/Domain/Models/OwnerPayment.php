<?php

namespace App\Modules\Finance\Domain\Models;

use App\Core\ActivityLog\Concerns\LogsAllChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OwnerPayment extends Model
{
    use LogsAllChanges, SoftDeletes;

    protected $table = 'finance_owner_payments';

    protected $fillable = ['owner_contact_id', 'property_id', 'type', 'amount', 'paid_on', 'payment_method', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['owner_contact_id' => 'integer', 'property_id' => 'integer', 'amount' => 'integer', 'paid_on' => 'date:Y-m-d', 'created_by' => 'integer'];
    }
}
