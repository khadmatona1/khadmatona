<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class AdAsset extends Model
{
    protected $table = 'ads_assets';

    protected $fillable = ['connection_id', 'type', 'external_id', 'name', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}
