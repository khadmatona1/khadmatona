<?php

namespace App\Modules\Contract\Domain\Models;

use App\Core\ActivityLog\Concerns\LogsAllChanges;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contract extends Model
{
    use LogsAllChanges, SoftDeletes;

    public const STATUSES = ['draft', 'printed', 'pending', 'signed', 'expired', 'cancelled'];

    protected $fillable = [
        'reference', 'verification_code', 'template', 'language', 'status', 'data', 'property_id', 'commercial_id', 'created_by',
        'starts_on', 'ends_on', 'amount_cents', 'printed_at', 'signed_at', 'signed_via', 'scan_path', 'financial_entry_id', 'alerts_sent',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array', 'alerts_sent' => 'array', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d',
            'printed_at' => 'datetime', 'signed_at' => 'datetime', 'amount_cents' => 'integer', 'property_id' => 'integer', 'commercial_id' => 'integer',
        ];
    }

    public function signers(): HasMany
    {
        return $this->hasMany(ContractSigner::class);
    }

    public function commercial(): BelongsTo
    {
        return $this->belongsTo(User::class, 'commercial_id');
    }

    public function value(string $key): string
    {
        return trim((string) ($this->data[$key] ?? ''));
    }
}
