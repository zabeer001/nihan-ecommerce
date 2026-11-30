<?php

namespace App\Services\Orders;

use App\Models\Variant;
use App\Models\StorefrontSetting;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Collection;

class StorefrontQuote
{
    public function deliveryOptions(bool $includeInactive = false): array
    {
        $configured = StorefrontSetting::find(1)?->delivery_options;
        if ($configured !== null) {
            return array_values(array_filter($configured, fn ($option) => $includeInactive || $option['active']));
        }
        $fee = filter_var(config('storefront.delivery_cents'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 100000000],
        ]);
        if ($fee === false) return [];
        return [['id' => '00000000-0000-4000-8000-000000000001', 'name' => 'Standard delivery', 'charge_cents' => $fee, 'active' => true]];
    }

    public function deliverySelection(?string $id = null, bool $required = false): array
    {
        $options = $this->deliveryOptions();
        abort_if(! $options, 503, 'Delivery is currently unavailable. Please contact the store.');
        if ($id === null && $required && StorefrontSetting::find(1)?->delivery_options !== null) {
            throw ValidationException::withMessages(['delivery_option_id' => 'Select a delivery area.']);
        }
        if ($id === null) return $options[0];
        foreach ($options as $option) {
            if ($option['id'] === $id) return $option;
        }
        throw ValidationException::withMessages(['delivery_option_id' => 'This delivery option is no longer available. Select another area.']);
    }

    public function deliveryCents(): int
    {
        return $this->deliverySelection()['charge_cents'];
    }

    public function withDeliveryOptions(array $quote, array $option): array
    {
        return $quote + [
            'delivery_options' => $this->deliveryOptions(),
            'delivery_option_id' => $option['id'],
            'delivery_option_name' => $option['name'],
        ];
    }

    public function variants(array $items, bool $lock = false): Collection
    {
        return Variant::query()
            ->with(['product' => fn ($query) => $query->withExists([
                'categories as has_active_category' => fn ($categories) => $categories->where('active', true),
            ])])
            ->whereIn('id', array_column($items, 'variant_id'))
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()
            ->keyBy('id');
    }

    public function quote(array $items, Collection $variants, int $delivery): array
    {
        $lines = [];
        $subtotal = 0;
        $available = true;

        foreach ($items as $item) {
            $variant = $variants->get($item['variant_id']);
            $product = $variant?->product;
            $eligible = $variant?->active && $product?->status === 'active' && $product->has_active_category;
            $issue = ! $eligible ? 'unavailable' : ($variant->stock < $item['quantity'] ? 'insufficient_stock' : null);
            $price = $eligible ? (int) $variant->price_cents : null;
            $total = $price === null ? null : $price * $item['quantity'];
            $image = $eligible && $variant->relationLoaded('images') && $product->relationLoaded('images')
                ? ($variant->images->first() ?? $product->images->first())
                : null;

            $lines[] = [
                'variant_id' => (int) $item['variant_id'],
                'quantity' => (int) $item['quantity'],
                'name' => $eligible ? $product->name : null,
                'slug' => $eligible ? $product->slug : null,
                'label' => $eligible ? ($variant->name ?: (implode(' / ', $variant->attributes ?? []) ?: $variant->sku)) : null,
                'sku' => $eligible ? $variant->sku : null,
                'attributes' => $eligible ? $variant->attributes : null,
                'image_url' => $image?->withUrl()['url'] ?? null,
                'price_cents' => $price,
                'total_cents' => $total,
                'issue' => $issue,
            ];
            $available = $available && $issue === null;
            $subtotal += $total ?? 0;
        }

        return [
            'items' => $lines,
            'available' => $available,
            'subtotal_cents' => $subtotal,
            'delivery_cents' => $delivery,
            'total_cents' => $subtotal + $delivery,
        ];
    }
}
