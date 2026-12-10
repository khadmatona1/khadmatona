<?php

namespace App\Modules\Contract\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class ContractSetting extends Model
{
    public const KEYS = ['agency_name', 'agency_address', 'agency_phone', 'rc', 'ice', 'if', 'patente', 'default_sale_fee', 'default_management_fee'];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** @return array<string, string> */
    public static function current(): array
    {
        $stored = static::query()->pluck('value', 'key')->all();
        $defaults = [
            'agency_name' => 'KHADMATONA GROUP', 'agency_address' => 'Avenue Mohammed VI, Marrakech', 'agency_phone' => '',
            'rc' => '', 'ice' => '', 'if' => '', 'patente' => '', 'default_sale_fee' => '2.5', 'default_management_fee' => '20',
        ];

        return array_map(fn ($v) => (string) $v, array_merge($defaults, array_intersect_key($stored, $defaults)));
    }
}
