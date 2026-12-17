<?php

use App\Models\User;
use App\Modules\Shop\Domain\Models\ShopOrder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Admin');
    Role::findOrCreate('Commercial');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
});

$valid = fn (array $o = []) => array_merge([
    'product' => 'zadibio-ma-al-ward',
    'full_name' => 'Fatima Zahra',
    'phone' => '06 12 34 56 78',
    'city' => 'مراكش',
    'quantity' => 2,
], $o);

test('a visitor can order and the price comes from the server', function () use ($valid) {
    $this->postJson('/api/v1/shop/orders', $valid(['unit_price' => 1, 'total' => 1]))
        ->assertCreated()
        ->assertJsonPath('data.total', 800)
        ->assertJsonPath('data.quantity', 2);

    $order = ShopOrder::sole();
    expect($order->phone)->toBe('+212612345678')
        ->and($order->unit_price)->toBe(400)
        ->and($order->brand)->toBe('ZADIBIO')
        ->and($order->status)->toBe('new');
    expect($this->admin->notifications()->count())->toBe(1);
});

test('a double submit does not create a second order', function () use ($valid) {
    $this->postJson('/api/v1/shop/orders', $valid())->assertCreated();
    $this->postJson('/api/v1/shop/orders', $valid(['phone' => '+212612345678']))->assertOk();
    expect(ShopOrder::count())->toBe(1);
});

test('bad phone, unknown product and the honeypot are refused', function () use ($valid) {
    $this->postJson('/api/v1/shop/orders', $valid(['phone' => '12345']))->assertStatus(422);
    $this->postJson('/api/v1/shop/orders', $valid(['product' => 'nope']))->assertStatus(422);
    $this->postJson('/api/v1/shop/orders', $valid(['website' => 'spam']))->assertStatus(422);
    expect(ShopOrder::count())->toBe(0);
});

test('only staff can list orders', function () use ($valid) {
    $this->postJson('/api/v1/shop/orders', $valid())->assertCreated();
    $this->getJson('/api/v1/shop/orders')->assertStatus(401);
    $this->actingAs(User::factory()->create())->getJson('/api/v1/shop/orders')->assertStatus(403);

    $this->actingAs($this->admin)->getJson('/api/v1/shop/orders?status=new')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.city', 'مراكش')
        ->assertJsonPath('meta.counts.new', 1);
});

test('staff can confirm an order and change the quantity', function () use ($valid) {
    $this->postJson('/api/v1/shop/orders', $valid())->assertCreated();
    $order = ShopOrder::sole();
    $commercial = User::factory()->create();
    $commercial->assignRole('Commercial');

    $this->actingAs($commercial)->patchJson("/api/v1/shop/orders/{$order->id}", ['status' => 'no_answer'])
        ->assertOk()->assertJsonPath('data.call_attempts', 1);

    $this->actingAs($commercial)->patchJson("/api/v1/shop/orders/{$order->id}", ['status' => 'confirmed', 'quantity' => 3, 'note' => 'livrer après 18h'])
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.total', 1200)
        ->assertJsonPath('data.handled_by_name', $commercial->name);
});
