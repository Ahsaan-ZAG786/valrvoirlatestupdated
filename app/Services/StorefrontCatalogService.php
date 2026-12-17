<?php

namespace App\Services;

use App\Models\Collection;
use App\Models\Product;

class StorefrontCatalogService
{
    public function catalog(): array
    {
        $collections = Collection::where('status', 'PUBLISHED')
            ->orderBy('position')
            ->orderBy('title')
            ->get(['handle', 'title', 'description']);

        $products = Product::where('status', 'ACTIVE')
            ->whereHas('variants', fn ($q) => $q->where('enabled', true))
            ->with([
                'variants' => fn ($q) => $q->where('enabled', true)->orderBy('position')->with('image'),
                'images' => fn ($q) => $q->orderBy('position')->with('media'),
                'collections' => fn ($q) => $q->where('status', 'PUBLISHED'),
            ])
            ->orderByDesc('created_at')
            ->get();

        return [
            'collections' => $collections->map(fn ($c) => [
                'handle' => $c->handle,
                'title' => $c->title,
                'description' => $c->description,
            ])->values(),
            'products' => $products->map(fn ($p) => $this->formatProduct($p))->values(),
        ];
    }

    public function product(string $handle): ?array
    {
        $product = Product::where('handle', $handle)
            ->where('status', 'ACTIVE')
            ->whereHas('variants', fn ($q) => $q->where('enabled', true))
            ->with([
                'variants' => fn ($q) => $q->where('enabled', true)->orderBy('position')->with('image'),
                'images' => fn ($q) => $q->orderBy('position')->with('media'),
                'collections' => fn ($q) => $q->where('status', 'PUBLISHED'),
            ])
            ->first();

        return $product ? $this->formatProduct($product) : null;
    }

    private function formatProduct(Product $p): array
    {
        $variants = $p->variants;
        $cheapest = $variants->sortBy('price_pence')->first();

        return [
            'id' => (string) $p->id,
            'handle' => $p->handle,
            'title' => $p->title,
            'vendor' => $p->vendor,
            'productType' => $p->product_type,
            'tags' => $p->tags ?? [],
            'descriptionHtml' => $p->description ?? '',
            'price' => $cheapest ? $cheapest->price_pence / 100 : 0,
            'compareAt' => ($cheapest && $cheapest->compare_pence && $cheapest->compare_pence > $cheapest->price_pence)
                ? $cheapest->compare_pence / 100
                : 0,
            'available' => $variants->contains(fn ($v) => $v->isAvailable()),
            'options' => $p->options ?? [],
            'collections' => $p->collections->pluck('handle')->values(),
            'images' => $p->images->filter(fn ($i) => $i->media !== null)->map(fn ($i) => [
                'url' => $i->media->url,
                'srcset' => $i->media->url,
                'alt' => $i->alt ?: $p->title,
                'kind' => $i->media->kind,
            ])->values(),
            'variants' => $variants->map(fn ($v) => [
                'id' => (string) $v->id,
                'title' => $v->title,
                'optionValues' => $v->option_values ?? new \stdClass(),
                'price' => $v->price_pence / 100,
                'compareAt' => ($v->compare_pence && $v->compare_pence > $v->price_pence) ? $v->compare_pence / 100 : 0,
                'available' => $v->isAvailable(),
                'image' => $v->image ? [
                    'url' => $v->image->url,
                    'srcset' => $v->image->url,
                ] : null,
            ])->values(),
        ];
    }
}
