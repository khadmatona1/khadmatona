<?php

namespace App\Modules\AdsManager\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class AdActionLog extends Model
{
    protected $table = 'ads_action_logs';

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'summary', 'details', 'created_at'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }
}
