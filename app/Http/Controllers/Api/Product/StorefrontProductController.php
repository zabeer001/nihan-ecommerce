<?php

namespace App\Http\Controllers\Api\Product;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Variant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontProductController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => Category::query()->where('active', true)->orderBy('name')->orderBy('id')->get(['id', 'name', 'content_cards', 'usage_guide']),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'category' => 'sometimes|string|max:100',
            'category_id' => 'sometimes|integer|min:1',
            'q' => 'nullable|string|max:100',
        ]);
        $category = $filters['category'] ?? null;
        $categoryId = $filters['category_id'] ?? null;
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $products = $this->published()
            ->when($categoryId !== null || $category !== null, fn ($query) => $query
                ->whereHas('categories', fn ($categories) => $categories->where('active', true)
                    ->when($categoryId !== null,
                        fn ($categories) => $categories->whereKey($categoryId),
                        fn ($categories) => $categories->whereRaw('LOWER(name) = ?', [mb_strtolower($category)]))))
            ->when($search !== '', fn ($query) => $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern]))
            ->withMin(['variants as price_cents' => fn ($variants) => $variants->where('active', true)], 'price_cents')
            ->latest('id')->simplePaginate(24);

        return response()->json([
            'data' => $products->getCollection()->map(fn (Product $product) => [
                'slug' => $product->slug,
                'name' => $product->name,
                'price_cents' => (int) $product->price_cents,
                'variants' => $product->variants->sortBy([['price_cents', 'asc'], ['id', 'asc']])->values()->map(fn (Variant $variant) => [
                    'id' => $variant->id,
                    'label' => $variant->name ?: (implode(' / ', $variant->attributes ?? []) ?: $variant->sku),
                    'price_cents' => (int) $variant->price_cents,
                    'compare_at_price_cents' => $variant->compare_at_price_cents,
                    'in_stock' => $variant->stock > 0,
                ]),
                'compare_at_price_cents' => $product->variants->sortBy([['price_cents', 'asc'], ['id', 'asc']])->first()?->compare_at_price_cents,
                'image' => $this->photo($product->images->first()
                    ?? $product->variants->first(fn (Variant $variant) => $variant->images->isNotEmpty())?->images->first()),
            ]),
            'has_more' => $products->hasMorePages(),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $product = $this->published()->withCount('variants')->where('slug', $slug)->firstOrFail();
        $first = $product->variants->first();

        return response()->json(['data' => [
            'slug' => $product->slug,
            'name' => $product->name,
            'short_description' => $product->short_description,
            'description' => $product->description,
            'meta_title' => $product->meta_title,
            'meta_description' => $product->meta_description,
            'meta_pixel_id' => $product->meta_pixel_id,
            'images' => $product->images->map(fn (ProductImage $image) => $this->photo($image)),
            'has_variants' => $product->variants_count > 1 || filled($first->name)
                || ! empty($first->attributes) || $first->images->isNotEmpty(),
            'variants' => $product->variants->map(fn (Variant $variant) => [
                'id' => $variant->id,
                'label' => $variant->name ?: (implode(' / ', $variant->attributes ?? []) ?: $variant->sku),
                'price_cents' => (int) $variant->price_cents,
                'compare_at_price_cents' => $variant->compare_at_price_cents,
                'in_stock' => $variant->stock > 0,
                'images' => $variant->images->map(fn (ProductImage $image) => $this->photo($image)),
            ]),
        ]]);
    }

    private function published(): Builder
    {
        return Product::query()->where('status', 'active')
            ->whereHas('categories', fn ($categories) => $categories->where('active', true))
            ->whereHas('variants', fn ($variants) => $variants->where('active', true))
            ->with(['images', 'variants' => fn ($variants) => $variants->where('active', true)->with([
                'images' => fn ($images) => $images->reorder('primary', 'desc')->orderBy('position')->orderBy('id'),
            ])]);
    }

    private function photo(?ProductImage $image): ?array
    {
        return $image ? ['id' => $image->id, 'url' => $image->withUrl()['url']] : null;
    }
}
