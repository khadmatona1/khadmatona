<?php

namespace Tests\Feature\Storefront;

use App\Modules\Orders\Application\OrderService;
use App\Modules\Orders\Domain\Enums\OrderStatus;
use App\Modules\Orders\Domain\Models\ShopOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StorefrontOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'storefront.meta.pixel_id' => '123456',
            'storefront.meta.access_token' => 'token',
            'storefront.meta.purchase_on' => 'confirme',
            'queue.default' => 'sync',
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
    }

    private function order(array $overrides = []): array
    {
        return $overrides + [
            'brand' => 'fertiman', 'pack' => 'fertiman_2', 'name' => 'Youssef Alaoui',
            'phone' => '06 61 23 45 67', 'city' => 'Marrakech', 'event_id' => 'lead-abc',
            'fbc' => 'fb.1.1.CLICK', 'fbp' => 'fb.1.1.123', 'event_source_url' => 'https://x.test/fertiman',
            'price' => 1, // ignored: the price always comes from config
        ];
    }

    public function test_landing_page_renders(): void
    {
        $this->get('/shop/fertiman')->assertOk()->assertSee('FertiMen')->assertSee('fertiman_2');
        $this->get('/shop/nothing')->assertNotFound();
    }

    public function test_order_lands_in_crm_with_config_price_and_sends_lead(): void
    {
        $this->postJson('/api/v1/storefront/orders', $this->order())->assertCreated();

        $order = ShopOrder::sole();
        $this->assertSame('site', $order->source);
        $this->assertSame(OrderStatus::Nouveau, $order->status);
        $this->assertSame('212661234567', $order->phone);
        $this->assertSame((int) config('storefront.brands.fertiman.packs.fertiman_2.price'), $order->total_mad);
        $this->assertSame('fb.1.1.CLICK', $order->attribution['fbc']);

        Http::assertSent(fn (Request $r) => $r['data'][0]['event_name'] === 'Lead'
            && $r['data'][0]['event_id'] === 'lead-abc'
            && $r['data'][0]['action_source'] === 'website');
    }

    public function test_purchase_is_sent_once_when_confirmed(): void
    {
        $this->postJson('/api/v1/storefront/orders', $this->order())->assertCreated();
        $order = ShopOrder::sole();
        $orders = app(OrderService::class);

        $orders->changeStatus($order, OrderStatus::Confirme);
        $orders->changeStatus($order->fresh(), OrderStatus::Livre);

        $purchases = Http::recorded(fn (Request $r) => ($r['data'][0]['event_name'] ?? null) === 'Purchase');
        $this->assertCount(1, $purchases);
        $event = $purchases->first()[0]['data'][0];
        $this->assertSame('purchase-'.$order->id, $event['event_id']);
        $this->assertSame('MAD', $event['custom_data']['currency']);
        $this->assertSame(hash('sha256', '212661234567'), $event['user_data']['ph'][0]);
    }

    public function test_no_purchase_for_cancelled_or_unconfigured(): void
    {
        $this->postJson('/api/v1/storefront/orders', $this->order())->assertCreated();
        app(OrderService::class)->changeStatus(ShopOrder::sole(), OrderStatus::Annule);
        Http::assertNotSent(fn (Request $r) => ($r['data'][0]['event_name'] ?? null) === 'Purchase');
    }

    public function test_invalid_pack_or_phone_is_rejected(): void
    {
        $this->postJson('/api/v1/storefront/orders', $this->order(['pack' => 'free']))->assertUnprocessable();
        $this->postJson('/api/v1/storefront/orders', $this->order(['phone' => 'abc']))->assertUnprocessable();
        $this->assertSame(0, ShopOrder::count());
    }
}
