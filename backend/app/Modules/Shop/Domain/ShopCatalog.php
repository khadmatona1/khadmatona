<?php

namespace App\Modules\Shop\Domain;

/**
 * Products sold through landing pages. Prices live here (server side) so a
 * visitor can never post their own price. Amounts are whole dirhams.
 */
final class ShopCatalog
{
    /** @var array<string, array{name: string, brand: string, price: int, max_quantity: int}> */
    public const PRODUCTS = [
        'biofert-ma-al-ward' => [
            'name' => 'ماء الورد',
            'brand' => 'BIOFERT',
            'price' => 400,
            'max_quantity' => 10,
        ],
    ];

    /** @return array{name: string, brand: string, price: int, max_quantity: int}|null */
    public static function find(string $slug): ?array
    {
        return self::PRODUCTS[$slug] ?? null;
    }
}
