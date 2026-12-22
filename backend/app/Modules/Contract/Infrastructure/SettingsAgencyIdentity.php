<?php

namespace App\Modules\Contract\Infrastructure;

use App\Core\Support\Contracts\AgencyIdentity;
use App\Modules\Contract\Domain\Models\ContractSetting;

class SettingsAgencyIdentity implements AgencyIdentity
{
    public function current(): array
    {
        $settings = ContractSetting::current();

        return [
            'name' => $settings['agency_name'],
            'address' => $settings['agency_address'],
            'phone' => $settings['agency_phone'],
            'rc' => $settings['rc'],
            'ice' => $settings['ice'],
            'cndp' => $settings['cndp'],
            'asks_identity' => $settings['stay_identity'] === '1',
            'stamp' => $settings['agency_stamp'],
        ];
    }
}
