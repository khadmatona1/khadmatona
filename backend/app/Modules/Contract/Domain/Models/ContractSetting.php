<?php

namespace App\Modules\Contract\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class ContractSetting extends Model
{
    public const KEYS = ['agency_name', 'agency_address', 'agency_phone', 'rc', 'ice', 'if', 'patente', 'cndp', 'stay_identity', 'default_sale_fee', 'default_management_fee', 'agency_stamp'];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** @return array<string, string> */
    public static function current(): array
    {
        $stored = static::query()->pluck('value', 'key')->all();
        $defaults = [
            'agency_name' => 'KHADMATONA GROUP SARL', 'agency_address' => 'RDC Prop. dite Jenan Ali 3-384, Imm. 6, Akyoud, Guéliz, Marrakech', 'agency_phone' => '06 60 62 86 93 · Fixe 05 25 42 68 50',
            'rc' => '183673 (Marrakech)', 'ice' => '003958427000078', 'if' => '', 'patente' => '',
            // CNDP receipt / authorisation number (law 09-08), shown to guests who give their ID.
            'cndp' => '',
            // '1' once the CNDP authorised it: guests then give their ID number and a copy online.
            'stay_identity' => '', 'default_sale_fee' => '2.5', 'default_management_fee' => '20',
            // Data URL (PNG/JPEG) of the official stamp + manager signature, printed on every contract.
            'agency_stamp' => '',
        ];

        return array_map(fn ($v) => (string) $v, array_merge($defaults, array_intersect_key($stored, $defaults)));
    }
}
