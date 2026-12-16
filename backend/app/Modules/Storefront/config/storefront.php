<?php

/*
 * Brand landing pages with a cash-on-delivery order form (Fertiman/Biofert).
 *
 * Pages are served by this backend on the landing-page host (STOREFRONT_DOMAIN,
 * e.g. offre.biofertmaroc.com, a DNS record pointing at the backend in
 * Coolify) as /{brand}, and always at /shop/{brand} on any host (preview). Orders land in the Orders module (CRM) and Meta receives a
 * server-side Purchase only once an order is confirmed or delivered, so ads
 * optimise on real buyers instead of form fills.
 *
 * Prices are in MAD, cash on delivery. A pack's `items` is what goes into the
 * order (product => quantity), so the CRM sees the real number of boxes.
 */
return [
    'domain' => env('STOREFRONT_DOMAIN'),

    'brands' => [
        'fertiman' => [
            'whatsapp' => env('STOREFRONT_FERTIMAN_WHATSAPP', ''),
            'packs' => [
                'fertiman_1' => [
                    'label' => 'علبة وحدة',
                    'sub' => 'كتكفي شهر',
                    'items' => ['fertiman' => 1],
                    'price' => (int) env('STOREFRONT_FERTIMAN_PRICE_1', 300),
                    'old_price' => null,
                    'badge' => null,
                ],
                'fertiman_2' => [
                    'label' => 'جوج علب',
                    'sub' => 'كيكفيو شهرين',
                    'items' => ['fertiman' => 2],
                    'price' => (int) env('STOREFRONT_FERTIMAN_PRICE_2', 550),
                    'old_price' => (int) env('STOREFRONT_FERTIMAN_PRICE_1', 300) * 2,
                    'badge' => 'الأكثر طلبا',
                ],
                'fertiman_3' => [
                    'label' => '3 علب',
                    'sub' => 'كيكفيو 3 شهور',
                    'items' => ['fertiman' => 3],
                    'price' => (int) env('STOREFRONT_FERTIMAN_PRICE_3', 750),
                    'old_price' => (int) env('STOREFRONT_FERTIMAN_PRICE_1', 300) * 3,
                    'badge' => 'أحسن ثمن',
                ],
                'couple' => [
                    'label' => 'باك الكوبل',
                    'sub' => 'للراجل + للمرا',
                    'items' => ['fertiman' => 1, 'bellafert' => 1],
                    'price' => (int) env('STOREFRONT_COUPLE_PRICE', 500),
                    'old_price' => (int) env('STOREFRONT_FERTIMAN_PRICE_1', 300) * 2,
                    'badge' => 'للزوجين',
                ],
            ],
            'default_pack' => 'fertiman_2',
        ],
    ],

    // Meta pixel / dataset and the Conversions API (server-side events).
    'meta' => [
        'pixel_id' => env('STOREFRONT_META_PIXEL_ID'),
        'access_token' => env('STOREFRONT_META_CAPI_TOKEN'),
        'api_version' => env('STOREFRONT_META_API_VERSION', 'v23.0'),
        // Facebook page id: needed to send WhatsApp (click-to-WhatsApp) orders.
        'page_id' => env('STOREFRONT_META_PAGE_ID'),
        // Optional: Events Manager > Test events code, to watch events live.
        'test_event_code' => env('STOREFRONT_META_TEST_EVENT_CODE'),
        // Which CRM status sends the Purchase: "confirme" (after the phone
        // confirmation, fast signal) or "livre" (delivered and paid).
        'purchase_on' => env('STOREFRONT_META_PURCHASE_ON', 'confirme'),
    ],
];
