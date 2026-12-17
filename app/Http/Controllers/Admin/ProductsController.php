<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\InventoryMovement;
use App\Models\Media;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Variant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductsController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::with(['variants', 'images.media', 'collections']);

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('handle', 'like', "%{$q}%")
                    ->orWhere('vendor', 'like', "%{$q}%")
                    ->orWhereHas('variants', fn ($vq) => $vq->where('sku', 'like', "%{$q}%"));
            });
        }

        if ($status = $request->query('status')) {
            if (in_array($status, ['ACTIVE', 'DRAFT', 'ARCHIVED'], true)) {
                $query->where('status', $status);
            }
        }

        if ($collectionId = $request->query('collection')) {
            $query->whereHas('collections', fn ($cq) => $cq->where('collections.id', $collectionId));
        }

        if ($stock = $request->query('stock')) {
            if ($stock === 'in') {
                $query->whereHas('variants', fn ($vq) => $vq->where('enabled', true)->where(fn ($w) => $w->where('track_stock', false)->orWhere('stock', '>', 0)));
            } elseif ($stock === 'out') {
                $query->whereDoesntHave('variants', fn ($vq) => $vq->where('enabled', true)->where(fn ($w) => $w->where('track_stock', false)->orWhere('stock', '>', 0)));
            } elseif ($stock === 'low') {
                $query->whereHas('variants', fn ($vq) => $vq->where('enabled', true)->where('track_stock', true)->where('stock', '>', 0)->whereColumn('stock', '<=', 'low_stock_at'));
            }
        }

        match ($request->query('sort')) {
            'created_asc' => $query->orderBy('created_at'),
            'price_asc' => $query->orderBy(
                Variant::selectRaw('MIN(price_pence)')
                    ->whereColumn('variants.product_id', 'products.id')
                    ->where('enabled', true)
            ),
            'price_desc' => $query->orderByDesc(
                Variant::selectRaw('MIN(price_pence)')
                    ->whereColumn('variants.product_id', 'products.id')
                    ->where('enabled', true)
            ),
            default => $query->orderByDesc('created_at'),
        };

        $products = $query->paginate(20)->withQueryString();
        $collections = Collection::orderBy('position')->orderBy('title')->get(['id', 'title']);
        $user = Auth::guard('admin')->user();

        return view('admin.products.index', [
            'products' => $products,
            'collections' => $collections,
            'canDelete' => $user->canManageMoney(),
            'filtered' => collect(['q', 'status', 'collection', 'stock'])
                ->contains(fn ($k) => filled($request->query($k))),
        ]);
    }

    public function create()
    {
        $collections = Collection::orderBy('position')->orderBy('title')->get(['id', 'title']);
        $initial = [
            'id' => null,
            'title' => '',
            'descriptionHtml' => '',
            'productType' => '',
            'vendor' => '',
            'tags' => [],
            'status' => 'DRAFT',
            'collectionIds' => [],
            'options' => [],
            'variants' => [[
                'id' => null,
                'title' => 'Default',
                'optionValues' => new \stdClass(),
                'price' => '0.00',
                'compareAt' => '',
                'cost' => '',
                'sku' => '',
                'barcode' => '',
                'stock' => 0,
                'enabled' => true,
                'imageMediaId' => null,
            ]],
            'media' => [],
            'trackStock' => true,
            'lowStockAt' => 3,
            'allowBackorder' => false,
            'physical' => true,
            'weight' => null,
            'weightUnit' => 'kg',
            'dims' => ['l' => null, 'w' => null, 'h' => null, 'unit' => 'cm'],
            'seoTitle' => '',
            'seoDescription' => '',
            'handle' => '',
        ];

        return view('admin.products.form', [
            'isNew' => true,
            'initial' => $initial,
            'collections' => $collections,
            'canDelete' => Auth::guard('admin')->user()->canManageMoney(),
        ]);
    }

    public function edit(Product $product)
    {
        $collections = Collection::orderBy('position')->orderBy('title')->get(['id', 'title']);

        return view('admin.products.form', [
            'isNew' => false,
            'initial' => $this->toFormPayload($product),
            'collections' => $collections,
            'canDelete' => Auth::guard('admin')->user()->canManageMoney(),
        ]);
    }

    public function showJson(Product $product): JsonResponse
    {
        return response()->json($this->toFormPayload($product));
    }

    public function store(Request $request): JsonResponse
    {
        return $this->saveProduct(null, $request);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        return $this->saveProduct($product, $request);
    }

    private function saveProduct(?Product $existing, Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'descriptionHtml' => ['nullable', 'string', 'max:50000'],
            'productType' => ['nullable', 'string', 'max:100'],
            'vendor' => ['nullable', 'string', 'max:100'],
            'tags' => ['nullable', 'array', 'max:30'],
            'status' => ['required', 'in:ACTIVE,DRAFT,ARCHIVED'],
            'collectionIds' => ['nullable', 'array'],
            'options' => ['nullable', 'array', 'max:3'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable'],
            'variants.*.title' => ['required', 'string', 'max:120'],
            'variants.*.optionValues' => ['nullable', 'array'],
            'variants.*.price' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'variants.*.compareAt' => ['nullable', 'regex:/^(\d{1,7}(\.\d{1,2})?)?$/'],
            'variants.*.cost' => ['nullable', 'regex:/^(\d{1,7}(\.\d{1,2})?)?$/'],
            'variants.*.sku' => ['nullable', 'string', 'max:64'],
            'variants.*.barcode' => ['nullable', 'string', 'max:64'],
            'variants.*.stock' => ['required', 'integer', 'min:0'],
            'variants.*.enabled' => ['boolean'],
            'variants.*.imageMediaId' => ['nullable'],
            'media' => ['nullable', 'array'],
            'trackStock' => ['boolean'],
            'lowStockAt' => ['integer', 'min:0'],
            'allowBackorder' => ['boolean'],
            'physical' => ['boolean'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'weightUnit' => ['in:g,kg,oz,lb'],
            'dims' => ['nullable', 'array'],
            'seoTitle' => ['nullable', 'string', 'max:70'],
            'seoDescription' => ['nullable', 'string', 'max:320'],
            'handle' => ['nullable', 'string', 'max:100'],
        ]);

        if ($data['status'] === 'ACTIVE') {
            $enabled = collect($data['variants'])->filter(fn ($v) => !empty($v['enabled']));
            if ($enabled->isEmpty()) {
                return response()->json(['error' => 'Enable at least one variant before making the product active.'], 422);
            }
            if ($enabled->contains(fn ($v) => (float) $v['price'] <= 0)) {
                return response()->json(['error' => 'Active products need a price above £0.00.'], 422);
            }
        }

        $productId = DB::transaction(function () use ($existing, $data) {
            $baseHandle = Str::slug((string) (($data['handle'] ?? null) ?: $data['title'])) ?: 'product';
            $handle = $baseHandle;
            $n = 1;
            while (Product::where('handle', $handle)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
                if (!empty($data['handle'])) {
                    abort(409, 'That URL handle is already used by another product.');
                }
                $handle = $baseHandle . '-' . (++$n);
            }

            $tags = collect($data['tags'] ?? [])->map(fn ($t) => strtolower(trim((string) $t)))->filter()->unique()->values()->all();
            $attrs = [
                'handle' => $handle,
                'title' => trim($data['title']),
                'description' => $data['descriptionHtml'] ?? null,
                'product_type' => $data['productType'] ?? null,
                'vendor' => $data['vendor'] ?? null,
                'tags' => $tags,
                'status' => $data['status'],
                'seo_title' => $data['seoTitle'] ?? null,
                'seo_description' => $data['seoDescription'] ?? null,
                'physical' => (bool) ($data['physical'] ?? true),
                'weight_unit' => $data['weightUnit'] ?? 'kg',
                'dimension_unit' => $data['dims']['unit'] ?? 'cm',
                'options' => $data['options'] ?? [],
            ];

            if ($existing) {
                $existing->update($attrs);
                $product = $existing;
            } else {
                $product = Product::create($attrs);
            }

            // Variants
            $prev = Variant::where('product_id', $product->id)->get()->keyBy('id');
            $keepIds = [];
            foreach ($data['variants'] as $i => $v) {
                $sku = isset($v['sku']) && trim((string) $v['sku']) !== '' ? trim((string) $v['sku']) : null;
                if ($sku !== null) {
                    $clash = Variant::where('sku', $sku)
                        ->when(!empty($v['id']), fn ($q) => $q->where('id', '!=', $v['id']))
                        ->exists();
                    if ($clash) {
                        abort(409, "SKU “{$sku}” is already used by another product or variant.");
                    }
                }

                $vd = [
                    'title' => trim($v['title']),
                    'option_values' => $v['optionValues'] ?? [],
                    'position' => $i,
                    'enabled' => (bool) ($v['enabled'] ?? true),
                    'price_pence' => (int) round(((float) $v['price']) * 100),
                    'compare_pence' => !empty($v['compareAt']) ? (int) round(((float) $v['compareAt']) * 100) : null,
                    'cost_pence' => !empty($v['cost']) ? (int) round(((float) $v['cost']) * 100) : null,
                    'sku' => $sku,
                    'barcode' => !empty($v['barcode']) ? trim((string) $v['barcode']) : null,
                    'stock' => (int) $v['stock'],
                    'track_stock' => (bool) ($data['trackStock'] ?? true),
                    'low_stock_at' => (int) ($data['lowStockAt'] ?? 3),
                    'allow_backorder' => (bool) ($data['allowBackorder'] ?? false),
                    'image_id' => !empty($v['imageMediaId']) ? (int) $v['imageMediaId'] : null,
                ];

                $old = !empty($v['id']) ? $prev->get((int) $v['id']) : null;
                if ($old) {
                    $oldStock = $old->stock;
                    $old->update($vd);
                    $keepIds[] = $old->id;
                    if ((int) $v['stock'] !== $oldStock) {
                        InventoryMovement::create([
                            'variant_id' => $old->id,
                            'delta' => (int) $v['stock'] - $oldStock,
                            'reason' => 'MANUAL_ADJUSTMENT',
                            'note' => 'Edited on product page',
                        ]);
                    }
                } else {
                    $created = Variant::create(array_merge($vd, ['product_id' => $product->id]));
                    $keepIds[] = $created->id;
                    if ((int) $v['stock'] > 0) {
                        InventoryMovement::create([
                            'variant_id' => $created->id,
                            'delta' => (int) $v['stock'],
                            'reason' => 'MANUAL_ADJUSTMENT',
                            'note' => 'Initial stock',
                        ]);
                    }
                }
            }
            Variant::where('product_id', $product->id)->whereNotIn('id', $keepIds)->delete();

            // Media
            ProductImage::where('product_id', $product->id)->delete();
            foreach ($data['media'] ?? [] as $i => $m) {
                ProductImage::create([
                    'product_id' => $product->id,
                    'media_id' => (int) $m['mediaId'],
                    'position' => $i,
                    'alt' => !empty($m['alt']) ? $m['alt'] : null,
                ]);
            }

            // Collections
            $syncData = [];
            foreach (array_values(array_unique($data['collectionIds'] ?? [])) as $pos => $cid) {
                $syncData[(int) $cid] = ['position' => $pos];
            }
            $product->collections()->sync($syncData);

            return $product->id;
        });

        return response()->json(['id' => (string) $productId], $existing ? 200 : 201);
    }

    public function destroy(Product $product): JsonResponse
    {
        if (!Auth::guard('admin')->user()->canManageMoney()) {
            return response()->json(['error' => 'Only an owner or admin can delete products.'], 403);
        }
        $product->delete();

        return response()->json(['ok' => true]);
    }

    public function duplicate(Product $product): JsonResponse
    {
        $product->load(['variants', 'images', 'collections']);
        $copy = DB::transaction(function () use ($product) {
            $base = Str::slug('copy-of-' . $product->title) ?: 'copy';
            $handle = $base;
            $n = 1;
            while (Product::where('handle', $handle)->exists()) {
                $handle = $base . '-' . (++$n);
            }

            $new = Product::create([
                'handle' => $handle,
                'title' => 'Copy of ' . $product->title,
                'description' => $product->description,
                'status' => 'DRAFT',
                'product_type' => $product->product_type,
                'vendor' => $product->vendor,
                'tags' => $product->tags,
                'options' => $product->options,
                'physical' => $product->physical,
                'weight_unit' => $product->weight_unit,
                'dimension_unit' => $product->dimension_unit,
            ]);

            foreach ($product->variants as $v) {
                Variant::create([
                    'product_id' => $new->id,
                    'title' => $v->title,
                    'option_values' => $v->option_values,
                    'position' => $v->position,
                    'enabled' => $v->enabled,
                    'price_pence' => $v->price_pence,
                    'compare_pence' => $v->compare_pence,
                    'cost_pence' => $v->cost_pence,
                    'sku' => null,
                    'stock' => $v->stock,
                    'low_stock_at' => $v->low_stock_at,
                    'track_stock' => $v->track_stock,
                    'allow_backorder' => $v->allow_backorder,
                ]);
            }

            $new->collections()->sync($product->collections->pluck('id')->all());

            return $new;
        });

        return response()->json(['id' => (string) $copy->id], 201);
    }

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'action' => ['required', 'in:publish,unpublish,archive,delete,set_stock'],
            'stock' => ['nullable', 'array'],
        ]);

        $ids = $data['ids'];
        $action = $data['action'];

        if ($action === 'delete') {
            if (!Auth::guard('admin')->user()->canManageMoney()) {
                return response()->json(['error' => 'Only an owner or admin can delete products.'], 403);
            }
            $affected = Product::whereIn('id', $ids)->delete();
            return response()->json(['affected' => $affected, 'skipped' => 0]);
        }

        if (in_array($action, ['archive', 'unpublish'], true)) {
            $affected = Product::whereIn('id', $ids)->update([
                'status' => $action === 'archive' ? 'ARCHIVED' : 'DRAFT',
            ]);
            return response()->json(['affected' => $affected, 'skipped' => 0]);
        }

        if ($action === 'publish') {
            $okIds = Product::whereIn('id', $ids)
                ->whereHas('variants', fn ($q) => $q->where('enabled', true)->where('price_pence', '>', 0))
                ->pluck('id')
                ->all();
            Product::whereIn('id', $okIds)->update(['status' => 'ACTIVE']);
            return response()->json(['affected' => count($okIds), 'skipped' => count($ids) - count($okIds)]);
        }

        if ($action === 'set_stock' && !empty($data['stock'])) {
            $mode = $data['stock']['mode'] ?? 'set';
            $qty = (int) ($data['stock']['quantity'] ?? 0);
            $affected = DB::transaction(function () use ($ids, $mode, $qty) {
                $variants = Variant::whereIn('product_id', $ids)->where('track_stock', true)->get();
                $n = 0;
                foreach ($variants as $v) {
                    $next = max(0, $mode === 'set' ? $qty : $v->stock + $qty);
                    if ($next === $v->stock) {
                        continue;
                    }
                    $delta = $next - $v->stock;
                    $v->update(['stock' => $next]);
                    InventoryMovement::create([
                        'variant_id' => $v->id,
                        'delta' => $delta,
                        'reason' => 'MANUAL_ADJUSTMENT',
                        'note' => 'Bulk inventory update',
                    ]);
                    $n++;
                }
                return $n;
            });
            return response()->json(['affected' => $affected, 'skipped' => 0]);
        }

        return response()->json(['error' => 'Unknown bulk action.'], 422);
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $files = $request->file('files', []);
        if (!is_array($files)) {
            $files = [$files];
        }
        if (empty($files)) {
            return response()->json(['error' => 'Choose at least one file.'], 422);
        }

        $results = [];
        foreach (array_slice($files, 0, 10) as $file) {
            $name = substr($file->getClientOriginalName(), 0, 120);
            $mime = $file->getMimeType() ?? '';
            $isImage = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
            $isVideo = in_array($mime, ['video/mp4', 'video/webm'], true);

            if (!$isImage && !$isVideo) {
                $results[] = ['name' => $name, 'error' => 'Unsupported file. Use JPG, PNG, WebP, GIF, MP4 or WebM.'];
                continue;
            }

            $filename = Str::uuid() . '.' . $file->extension();
            $bytes = $file->getSize();
            [$provider, $url] = app(\App\Services\CatalogMedia::class)->store($file, $filename, $mime);

            $media = Media::create([
                'kind' => $isVideo ? 'video' : 'image',
                'provider' => $provider,
                'public_id' => $filename,
                'url' => $url,
                'mime_type' => $mime,
                'bytes' => $bytes,
            ]);

            $results[] = [
                'name' => $name,
                'id' => (string) $media->id,
                'kind' => $media->kind,
                'url' => $url,
            ];
        }

        return response()->json(['results' => $results]);
    }

    public function deleteMedia(Media $media): JsonResponse
    {
        if (ProductImage::where('media_id', $media->id)->exists() || Variant::where('image_id', $media->id)->exists()) {
            return response()->json(['error' => 'Media is still in use.'], 409);
        }
        if ($media->provider === 'blob') {
            app(\App\Services\CatalogMedia::class)->remove($media->url);
        } elseif ($media->public_id && file_exists(public_path('uploads/' . $media->public_id))) {
            @unlink(public_path('uploads/' . $media->public_id));
        }
        $media->delete();

        return response()->json(['ok' => true]);
    }

    private function toFormPayload(Product $product): array
    {
        $product->load(['variants', 'images.media', 'collections']);
        $first = $product->variants->first();

        return [
            'id' => (string) $product->id,
            'title' => $product->title,
            'descriptionHtml' => $product->description ?? '',
            'productType' => $product->product_type ?? '',
            'vendor' => $product->vendor ?? '',
            'tags' => $product->tags ?? [],
            'status' => $product->status,
            'collectionIds' => $product->collections->pluck('id')->map(fn ($id) => (string) $id)->values()->all(),
            'options' => $product->options ?? [],
            'variants' => $product->variants->map(fn ($v) => [
                'id' => (string) $v->id,
                'title' => $v->title,
                'optionValues' => $v->option_values ?: new \stdClass(),
                'price' => number_format($v->price_pence / 100, 2, '.', ''),
                'compareAt' => $v->compare_pence !== null ? number_format($v->compare_pence / 100, 2, '.', '') : '',
                'cost' => $v->cost_pence !== null ? number_format($v->cost_pence / 100, 2, '.', '') : '',
                'sku' => $v->sku ?? '',
                'barcode' => $v->barcode ?? '',
                'stock' => $v->stock,
                'enabled' => $v->enabled,
                'imageMediaId' => $v->image_id ? (string) $v->image_id : null,
            ])->values()->all(),
            'media' => $product->images->filter(fn ($i) => $i->media !== null)->map(fn ($i) => [
                'mediaId' => (string) $i->media_id,
                'url' => $i->media->url,
                'kind' => $i->media->kind,
                'alt' => $i->alt ?? '',
            ])->values()->all(),
            'trackStock' => $first ? $first->track_stock : true,
            'lowStockAt' => $first ? $first->low_stock_at : 3,
            'allowBackorder' => $first ? $first->allow_backorder : false,
            'physical' => $product->physical,
            'weight' => null,
            'weightUnit' => $product->weight_unit,
            'dims' => ['l' => null, 'w' => null, 'h' => null, 'unit' => $product->dimension_unit],
            'seoTitle' => $product->seo_title ?? '',
            'seoDescription' => $product->seo_description ?? '',
            'handle' => $product->handle,
        ];
    }
}
