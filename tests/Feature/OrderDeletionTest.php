<?php

use App\Http\Controllers\Api\Orders\Services\OrderWorkflowService;
use App\Http\Controllers\Api\Dashboard\Services\DashboardSummaryService;
use App\Models\Order;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => 'admin']);
    $product = Product::create(['name' => 'Refill', 'slug' => 'delete-refill', 'status' => 'active']);
    $product->categories()->attach(Category::create(['name' => 'Fragrance', 'active' => true]));
    $this->variant = $product->variants()->create([
        'sku' => 'DELETE-REFILL', 'attributes' => [], 'combination' => hash('sha256', 'delete-refill'),
        'price_cents' => 15000, 'stock' => 10, 'active' => true,
    ]);
    $this->payload = [
        'submission_key' => (string) Str::uuid(), 'customer_name' => 'Customer',
        'phone' => '01700000000', 'address' => 'Dhaka', 'delivery_cents' => 8000,
        'items' => [['variant_id' => $this->variant->id, 'quantity' => 2]],
    ];
    $this->order = app(OrderWorkflowService::class)->create($this->payload, $this->admin->id);
    $this->actingAs($this->admin, 'api');
});

it('requires delete permission independently of update permission', function () {
    $role = Role::create(['name' => 'order-editor', 'guard_name' => 'api']);
    $role->givePermissionTo(['orders.view', 'orders.update']);
    $staff = User::factory()->create(['role' => $role->name]);
    $this->actingAs($staff, 'api')->deleteJson('/api/admin/orders/'.$this->order->id)->assertForbidden();
    expect($this->variant->fresh()->stock)->toBe(8);
    $this->assertNotSoftDeleted('orders', ['id' => $this->order->id]);

    $role->syncPermissions(['orders.view', 'orders.delete']);
    $this->deleteJson('/api/admin/orders/'.$this->order->id)->assertNoContent();
});

it('returns stock once for active orders and preserves history', function (string $status) {
    $this->order->update(['status' => $status]);
    $id = $this->order->id;
    $this->deleteJson('/api/admin/orders/'.$id)->assertNoContent();
    $this->assertSoftDeleted('orders', ['id' => $id]);
    $this->assertDatabaseHas('order_items', ['order_id' => $id, 'quantity' => 2]);
    $this->assertDatabaseHas('order_status_events', ['order_id' => $id, 'status' => 'Cancelled']);
    expect($this->variant->fresh()->stock)->toBe(10)
        ->and(DB::table('stock_movements')->where('order_id', $id)->sum('quantity'))->toBe(0);
    $this->deleteJson('/api/admin/orders/'.$id)->assertNotFound();
    $this->getJson('/api/admin/orders/'.$id)->assertNotFound();
    $this->getJson('/api/admin/orders?reference='.$id)->assertJsonPath('total', 0);
    $this->patchJson('/api/admin/orders/'.$id.'/status', ['status' => 'Confirmed'])->assertNotFound();
    expect($this->variant->fresh()->stock)->toBe(10);
})->with(['Pending', 'Confirmed', 'Processing', 'Shipped']);

it('does not return stock again for cancelled orders or return delivered stock', function (string $status) {
    $workflow = app(OrderWorkflowService::class);
    if ($status === 'Cancelled') {
        $workflow->status($this->order->id, 'Cancelled', $this->admin->id);
    } else {
        foreach (['Confirmed', 'Processing', 'Shipped', 'Delivered'] as $next) {
            $workflow->status($this->order->id, $next, $this->admin->id);
        }
    }
    $stock = $this->variant->fresh()->stock;
    $movements = DB::table('stock_movements')->count();
    $this->deleteJson('/api/admin/orders/'.$this->order->id)->assertNoContent();
    expect($this->variant->fresh()->stock)->toBe($stock)
        ->and(DB::table('stock_movements')->count())->toBe($movements)
        ->and(Order::withTrashed()->findOrFail($this->order->id)->status)->toBe($status);
    $summary = app(DashboardSummaryService::class)->handle();
    expect($summary['delivered_sales_cents'])->toBe(0)
        ->and(array_sum(array_column($summary['monthly_activity'], 'sales_cents')))->toBe(0);
})->with(['Delivered', 'Cancelled']);

it('rejects replay of a deleted order without reserving stock again', function () {
    $this->deleteJson('/api/admin/orders/'.$this->order->id)->assertNoContent();
    $this->postJson('/api/admin/orders', $this->payload)
        ->assertUnprocessable()->assertJsonValidationErrors('submission_key');
    expect($this->variant->fresh()->stock)->toBe(10);
});

it('adds order deletion to the role permission options', function () {
    expect(config('rbac.permissions'))->toContain('orders.delete');
    $this->getJson('/api/admin/roles/options')->assertOk()->assertJsonFragment(['name' => 'orders.delete']);
});
