<?php

namespace App\Modules\Contract\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class ContractDocument extends Model
{
    public const CATEGORIES = ['owner', 'client', 'property', 'contract', 'other'];

    protected $fillable = ['property_id', 'contract_id', 'category', 'label', 'path', 'mime', 'size', 'uploaded_by'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['property_id' => 'integer', 'contract_id' => 'integer', 'size' => 'integer'];
    }
}
