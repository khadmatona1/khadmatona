<?php

use App\Models\User;
use App\Modules\Orders\Application\OrderService;
use App\Modules\Orders\Domain\Enums\OrderStatus;
use App\Modules\Orders\Domain\Events\ShopOrderStatusChanged;
use App\Modules\Orders\Domain\Models\ShopOrder;
use App\Modules\WhatsApp\Application\InboundWebhookProcessor;
use App\Modules\WhatsApp\Application\WhatsAppMessenger;
use App\Modules\WhatsApp\Domain\Contracts\AgentBrain;
use App\Modules\WhatsApp\Domain\Contracts\SpeechToText;
use App\Modules\WhatsApp\Domain\Contracts\WhatsAppGateway;
use App\Modules\WhatsApp\Domain\Enums\CrmStatus;
use App\Modules\WhatsApp\Domain\Enums\MessageSenderType;
use App\Modules\WhatsApp\Domain\Models\AiUsage;
use App\Modules\WhatsApp\Domain\Models\BotSettings;
use App\Modules\WhatsApp\Domain\Models\Conversation;
use App\Modules\WhatsApp\Domain\Models\ShopBotSettings;
use App\Modules\WhatsApp\Domain\Models\WhatsAppNumber;
use Illuminate\Support\Facades\Event;
use Spatie\Permission\Models\Role;
use Tests\Support\FakeAgentBrain;
use Tests\Support\FakeSpeechToText;
use Tests\Support\FakeWhatsAppGateway;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    config([
        'app.frontend_url' => 'https://khadmatona.com',
        'services.whatsapp.phone_number_id' => '111222333',
        'services.whatsapp.lead_bot.enabled' => true,
        'services.whatsapp.lead_bot.hours' => 'always',
        'services.whatsapp.lead_bot.free_monthly_limit' => 900,
        'services.whatsapp.ai_agent.shop_debounce_seconds' => 0,
        'services.whatsapp.ai_agent.debounce_seconds' => 0,
    ]);
    $this->travelTo('2026-12-14 10:00:00');

    $this->fake = new FakeWhatsAppGateway;
    $this->app->instance(WhatsAppGateway::class, $this->fake);
    $this->brain = new FakeAgentBrain;
    $this->app->instance(AgentBrain::class, $this->brain);
    $this->app->instance(SpeechToText::class, new FakeSpeechToText);

    $this->girl = User::factory()->create();
    $this->girl->assignRole('Commercial');
    WhatsAppNumber::create(['provider' => 'meta', 'phone_number_id' => '999888777', 'display_phone' => '+212 6 00 00 00 00', 'brand' => 'fertiman', 'user_id' => $this->girl->id]);

    ShopBotSettings::editable('fertiman')->fill([
        'ai_enabled' => true, 'ai_cap_mad' => 500, 'ai_scope' => 'meta',
        'catalog' => [
            ['code' => 'F1', 'label' => 'Fertiman 1 boîte', 'price_mad' => 299, 'details' => '1 mois'],
            ['code' => 'F3', 'label' => 'Fertiman 3 boîtes', 'price_mad' => 599, 'details' => '3 mois'],
        ],
        'instructions' => 'التوصيل فابور فكاع المغرب.',
    ])->save();

    $this->seq = 0;
    $this->receive = function (array $message, string $number = '999888777', string $from = '212612345678', bool $ad = true) {
        $raw = $message + ['from' => $from, 'id' => 'wamid.S'.++$this->seq, 'timestamp' => (string) now()->timestamp];
        if ($ad && $this->seq === 1) {
            $raw['referral'] = ['source_type' => 'ad', 'source_id' => '120211', 'ctwa_clid' => 'clid-xyz', 'source_url' => 'https://fb.me/x'];
        }
        app(InboundWebhookProcessor::class)->process(['entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => $number],
            'contacts' => [['profile' => ['name' => 'Hassan'], 'wa_id' => $from]],
            'messages' => [$raw],
        ]]]]]]);
        $this->travel(10)->seconds();
    };
    $this->text = fn (string $body, ...$rest) => ($this->receive)(['type' => 'text', 'text' => ['body' => $body]], ...$rest);
});

test('a Fertiman ad lead is answered by the shop bot, which takes the order', function () {
    Event::fake([ShopOrderStatusChanged::class]);
    $this->brain->then('مرحبا بيك 🙏 Fertiman كاين ب 299 درهم للعلبة و 599 ل3 علب، والتوصيل فابور. شمن باك بغيتي؟');

    ($this->text)('شحال؟');

    $c = Conversation::where('business_phone_number_id', '999888777')->first();
    expect($c->bot_step)->toBe('shop')
        ->and(end($this->fake->texts)['body'])->toContain('299')
        ->and($this->fake->interactives)->toBe([])
        ->and($this->brain->calls[0]['system'])->toContain('Fertiman')->toContain('code F3: Fertiman 3 boîtes = 599 DH')->toContain('التوصيل فابور')
        ->and($this->brain->calls[0]['system'])->not->toContain('real-estate')
        ->and(collect($this->brain->calls[0]['tools'])->pluck('name')->all())->toBe(['save_order', 'hand_off'])
        ->and(AiUsage::where('brand', 'fertiman')->count())->toBe(1);

    $this->brain
        ->then('', [['name' => 'save_order', 'input' => ['items' => [['code' => 'F3', 'qty' => 1]], 'customer_name' => 'Hassan Alaoui', 'city' => 'Agadir', 'address' => 'Hay Dakhla, rue 12, n° 5']]])
        ->then('صافي تسجلات الطلبية ديالك: 3 علب ب 599 درهم لأكادير ✅ غادي يتصل بيك واحد من الفريق باش يأكد.');
    ($this->text)('بغيت 3 علب، حسن العلوي، أكادير حي الداخلة زنقة 12 رقم 5');

    $order = ShopOrder::sole();
    expect($order->brand)->toBe('fertiman')
        ->and($order->source)->toBe('whatsapp')
        ->and($order->status)->toBe(OrderStatus::Nouveau)
        ->and($order->phone)->toBe('212612345678')
        ->and($order->total_mad)->toBe(599)
        ->and($order->items)->toBe([['label' => 'Fertiman 3 boîtes', 'qty' => 1, 'price_mad' => 599]])
        ->and($order->conversation_id)->toBe($c->id)
        ->and($order->attribution['ctwa_clid'])->toBe('clid-xyz')
        ->and($order->attribution['ad_id'])->toBe('120211')
        ->and($c->fresh()->crm_status)->toBe(CrmStatus::Qualifie)
        ->and($this->brain->lastToolResults()[0])->toContain('total 599 DH')
        ->and(end($this->fake->texts)['body'])->toContain('تسجلات');
    Event::assertDispatched(ShopOrderStatusChanged::class, fn ($e) => $e->to === OrderStatus::Nouveau && $e->from === null);

    // A correction updates the same order instead of creating a second one.
    $this->brain
        ->then('', [['name' => 'save_order', 'input' => ['items' => [['code' => 'F1', 'qty' => 2]], 'customer_name' => 'Hassan Alaoui', 'city' => 'Agadir', 'address' => 'Hay Dakhla, rue 12, n° 5']]])
        ->then('تبدلات ✅');
    ($this->text)('لا بدلها جوج علب ديال وحدة');
    expect(ShopOrder::count())->toBe(1)->and(ShopOrder::sole()->total_mad)->toBe(598);
});

test('the shop bot stays silent when the team writes, and never runs the real-estate bot on a shop number', function () {
    BotSettings::editable()->fill(['enabled' => true, 'ai_enabled' => true])->save();
    $this->brain->then('مرحبا 🙏');
    ($this->text)('Bonjour ! Puis-je en savoir plus à ce sujet ?');
    expect($this->fake->interactives)->toBe([]); // no Khadmatona buttons

    $c = Conversation::where('business_phone_number_id', '999888777')->first();
    app(WhatsAppMessenger::class)->sendText($c, 'أنا سميرة من الفريق', MessageSenderType::Agent, $this->girl);

    $before = count($this->brain->calls);
    ($this->text)('واخا');
    expect(count($this->brain->calls))->toBe($before)->and($c->fresh()->bot_step)->toBe('handoff');
});

test('the shop bot ignores leads that do not come from a Meta ad by default, and stops at its own cap', function () {
    ($this->text)('salam', '999888777', '212611111111', false);
    expect($this->brain->calls)->toBe([]);

    ShopBotSettings::editable('fertiman')->fill(['ai_cap_mad' => 0])->save();
    ($this->text)('salam', '999888777', '212622222222', true);
    expect($this->brain->calls)->toBe([]);
});

test('orders CRM: staff list, filter, confirm; a commercial only sees their brand', function () {
    $service = app(OrderService::class);
    $f = $service->create(['brand' => 'fertiman', 'phone' => '0612345678', 'customer_name' => 'Ali', 'city' => 'Fès', 'items' => [['label' => 'Fertiman 1', 'qty' => 1, 'price_mad' => 299]], 'source' => 'site']);
    $service->create(['brand' => 'biofert', 'phone' => '+212 7 11 22 33 44', 'customer_name' => 'Sara']);
    expect($f->phone)->toBe('212612345678')->and($f->total_mad)->toBe(299);

    $this->actingAs($this->girl)->getJson('/api/v1/shop/orders?status=nouveau')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.customer_name', 'Ali');

    $this->actingAs($this->girl)->patchJson('/api/v1/shop/orders/'.$f->id, ['status' => 'confirme', 'ameex_code' => 'AMX123'])
        ->assertOk()->assertJsonPath('data.status', 'confirme');
    expect($f->fresh()->confirmed_at)->not->toBeNull();

    $other = ShopOrder::where('brand', 'biofert')->first();
    $this->actingAs($this->girl)->getJson('/api/v1/shop/orders/'.$other->id)->assertForbidden();

    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin)->getJson('/api/v1/shop/orders/counts')->assertOk()
        ->assertJsonPath('data.nouveau.count', 1)->assertJsonPath('data.confirme.count', 1)->assertJsonPath('data.confirme.mad', 299);
});

test('admin edits the shop bot packs and prices', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');
    $this->actingAs($admin)->putJson('/api/v1/whatsapp/shop-bot/biofert', [
        'ai_enabled' => true, 'ai_cap_mad' => 400,
        'catalog' => [['code' => 'B2', 'label' => '2 BellaFert + 1 FertiMen', 'price_mad' => 549, 'details' => '']],
    ])->assertOk()->assertJsonPath('data.catalog.0.price_mad', 549)->assertJsonPath('data.ai_cap_mad', 400);

    $this->actingAs($this->girl)->getJson('/api/v1/whatsapp/shop-bot/biofert')->assertForbidden();
});

test('on the ECOMZADI deployment an unbranded number gets the shop bot, not the real-estate bot', function () {
    config(['services.shop.default_brand' => 'fertiman']);
    $this->brain->then('مرحبا 🙏');

    ($this->text)('salam', '111222333');

    $c = Conversation::where('business_phone_number_id', '111222333')->first();
    expect($c->bot_step)->toBe('shop')->and($this->fake->interactives)->toBe([])
        ->and($this->brain->calls[0]['system'])->toContain('Fertiman');
});
