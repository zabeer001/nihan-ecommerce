<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\StorefrontSetting;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->inside = ['id' => (string) Str::uuid(), 'name' => 'Inside Dhaka', 'charge_cents' => 6000, 'active' => true];
    $this->outside = ['id' => (string) Str::uuid(), 'name' => 'Outside Dhaka', 'charge_cents' => 12000, 'active' => true];
    StorefrontSetting::updateOrCreate(['id' => 1], ['delivery_options' => [$this->inside, $this->outside]]);
    $product = Product::create(['name' => 'Delivery test', 'slug' => 'delivery-test', 'status' => 'active']);
    $category = Category::create(['name' => 'Delivery category', 'active' => true]);
    $product->categories()->attach($category);
    $this->variant = $product->variants()->create(['sku' => 'DELIVERY-TEST', 'attributes' => [], 'combination' => hash('sha256', 'delivery'), 'price_cents' => 15000, 'stock' => 5, 'active' => true]);
    $this->items = [['variant_id' => $this->variant->id, 'quantity' => 1]];
    $this->payload = ['items' => [$this->items[0] + ['price_cents' => 15000]], 'delivery_option_id' => $this->outside['id'], 'delivery_cents' => 12000, 'submission_key' => (string) Str::uuid(), 'tracking_secret' => bin2hex(random_bytes(32)), 'customer_name' => 'Customer', 'phone' => '01700000000', 'address' => 'Delivery address'];
});

it('protects delivery settings with a separate RBAC permission and validates charges', function () {
    $this->getJson('/api/admin/settings/delivery')->assertUnauthorized();
    $user = User::factory()->create(['role' => 'delivery-editor']);
    $role = Role::findOrCreate('delivery-editor', 'api');
    $this->actingAs($user, 'api')->getJson('/api/admin/settings/delivery')->assertForbidden();
    $this->putJson('/api/admin/settings/delivery', ['options' => []])->assertForbidden();
    $role->givePermissionTo(Permission::findOrCreate('delivery.manage', 'api'));
    $this->getJson('/api/admin/settings/delivery')->assertOk()->assertJsonCount(2, 'data');
    $this->putJson('/api/admin/settings/delivery', ['options' => [array_replace($this->inside, ['charge_cents' => -1])]])->assertUnprocessable();
    $this->putJson('/api/admin/settings/delivery', ['options' => [$this->inside, $this->inside]])->assertUnprocessable();
    $this->putJson('/api/admin/settings/delivery', ['options' => [array_replace($this->inside, ['charge_cents' => 0])]])->assertOk()->assertJsonPath('data.0.charge_cents', 0);
});

it('calculates the selected area and saves its name and fee as an order snapshot', function () {
    $this->postJson('/api/storefront/quote', ['items' => $this->items])->assertOk()->assertJsonCount(2, 'delivery_options')->assertJsonPath('delivery_cents', 6000);
    $this->postJson('/api/storefront/quote', ['items' => $this->items, 'delivery_option_id' => $this->outside['id']])->assertOk()->assertJsonPath('delivery_cents', 12000)->assertJsonPath('total_cents', 27000);
    $receipt = $this->postJson('/api/storefront/orders', $this->payload)->assertOk()->assertJsonPath('delivery_option_name', 'Outside Dhaka')->assertJsonPath('total_cents', 27000)->json();
    $order = Order::findOrFail($receipt['reference']);
    expect($order->delivery_option_id)->toBe($this->outside['id']);
    StorefrontSetting::whereKey(1)->update(['delivery_options' => []]);
    $this->postJson('/api/storefront/orders', $this->payload)->assertOk()->assertExactJson($receipt);
    $this->postJson('/api/storefront/tracking', ['tracking_secret' => $this->payload['tracking_secret']])->assertOk()->assertExactJson($receipt);
});

it('rejects tampered fees missing selections and disabled areas without consuming stock', function () {
    $this->postJson('/api/storefront/orders', array_replace($this->payload, ['delivery_cents' => 0]))->assertConflict()->assertJsonPath('quote.delivery_cents', 12000);
    $this->postJson('/api/storefront/orders', array_diff_key($this->payload, ['delivery_option_id' => true]))->assertUnprocessable()->assertJsonValidationErrors('delivery_option_id');
    StorefrontSetting::whereKey(1)->update(['delivery_options' => [$this->inside, array_replace($this->outside, ['active' => false])]]);
    $this->postJson('/api/storefront/quote', ['items' => $this->items])->assertOk()->assertJsonCount(1, 'delivery_options');
    $this->postJson('/api/storefront/orders', $this->payload)->assertUnprocessable()->assertJsonValidationErrors('delivery_option_id');
    $this->assertDatabaseCount('orders', 0);
    expect($this->variant->fresh()->stock)->toBe(5);
});

it('returns an updated quote when an area charge changes before submission', function () {
    StorefrontSetting::whereKey(1)->update(['delivery_options' => [array_replace($this->outside, ['charge_cents' => 14000])]]);
    $this->postJson('/api/storefront/orders', $this->payload)->assertConflict()->assertJsonPath('quote.delivery_cents', 14000)->assertJsonPath('quote.delivery_option_id', $this->outside['id']);
    $this->assertDatabaseCount('orders', 0);
});
