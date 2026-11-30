<?php

use App\Http\Controllers\Api\Product\Services\ProductStoreService;
use App\Http\Controllers\Api\Product\Services\ProductUpdateService;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;

it('saves, updates and clears a short description independently of the full description', function () {
    $user = User::factory()->create();
    $category = Category::create(['name' => 'Fragrance', 'active' => true]);
    $data = [
        'name' => 'Test fragrance', 'slug' => 'test-fragrance', 'status' => 'active',
        'category_ids' => [$category->id], 'description' => "Full description.\nMore details.",
        'short_description' => 'A brief summary.',
    ];
    $request = Request::create('/', 'POST', $data);
    $request->setUserResolver(fn () => $user);
    app(ProductStoreService::class)->handle($request);
    $product = Product::where('slug', 'test-fragrance')->sole();
    expect($product->short_description)->toBe('A brief summary.')
        ->and($product->description)->toBe($data['description']);
    $this->getJson('/api/storefront/products/test-fragrance')->assertOk()
        ->assertJsonPath('data.short_description', 'A brief summary.')
        ->assertJsonPath('data.description', $data['description']);

    foreach ([['short_description' => 'Updated summary.'], [], ['short_description' => null]] as $changes) {
        $payload = array_diff_key($data, ['short_description' => true]);
        $request = Request::create('/', 'PUT', [...$payload, ...$changes]);
        $request->setUserResolver(fn () => $user);
        app(ProductUpdateService::class)->handle($request, $product);
        expect($product->fresh()->short_description)->toBe(array_key_exists('short_description', $changes) ? $changes['short_description'] : 'Updated summary.')
            ->and($product->fresh()->description)->toBe($data['description']);
    }
});
