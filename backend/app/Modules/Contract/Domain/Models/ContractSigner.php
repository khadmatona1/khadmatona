<?php

namespace App\Modules\Contract\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractSigner extends Model
{
    protected $fillable = [
        'contract_id', 'slot', 'name', 'phone', 'channel', 'token', 'token_hash', 'sent_at', 'expires_at', 'opened_at', 'open_count',
        'signed_at', 'signature_path', 'identity_paths', 'signed_ip', 'signed_user_agent',
    ];

    protected $hidden = ['token', 'token_hash', 'signature_path', 'identity_paths', 'signed_ip', 'signed_user_agent'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted', 'identity_paths' => 'array', 'sent_at' => 'datetime', 'expires_at' => 'datetime',
            'opened_at' => 'datetime', 'signed_at' => 'datetime', 'open_count' => 'integer',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
