@extends('admin.layout')
@section('title', 'Products | VALEVOIR Admin')

@section('content')
@php $gbp = fn (int $p) => '£' . number_format($p / 100, 2); @endphp
<div class="row between wrap">
  <h1 class="page-title">Products</h1>
  <a class="btn primary" href="{{ route('admin.products.new') }}">Add product</a>
</div>

<form class="card row wrap gap filters" method="GET" action="{{ route('admin.products') }}" role="search">
  <input name="q" value="{{ request('q') }}" placeholder="Search title, SKU, vendor or tag" class="grow">
  <select name="status" aria-label="Status">
    <option value="">All statuses</option>
    <option value="ACTIVE" {{ request('status') === 'ACTIVE' ? 'selected' : '' }}>Active</option>
    <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>Draft</option>
    <option value="ARCHIVED" {{ request('status') === 'ARCHIVED' ? 'selected' : '' }}>Archived</option>
  </select>
  <select name="collection" aria-label="Category">
    <option value="">All categories</option>
    @foreach($collections as $c)
      <option value="{{ $c->id }}" {{ (string) request('collection') === (string) $c->id ? 'selected' : '' }}>{{ $c->title }}</option>
    @endforeach
  </select>
  <select name="stock" aria-label="Inventory">
    <option value="">Any inventory</option>
    <option value="in" {{ request('stock') === 'in' ? 'selected' : '' }}>In stock</option>
    <option value="low" {{ request('stock') === 'low' ? 'selected' : '' }}>Low stock</option>
    <option value="out" {{ request('stock') === 'out' ? 'selected' : '' }}>Out of stock</option>
  </select>
  <select name="sort" aria-label="Sort">
    <option value="">Newest first</option>
    <option value="created_asc" {{ request('sort') === 'created_asc' ? 'selected' : '' }}>Oldest first</option>
    <option value="price_asc" {{ request('sort') === 'price_asc' ? 'selected' : '' }}>Price: low to high</option>
    <option value="price_desc" {{ request('sort') === 'price_desc' ? 'selected' : '' }}>Price: high to low</option>
  </select>
  <button class="btn" type="submit">Apply</button>
  @if($filtered)
    <a class="btn" href="{{ route('admin.products') }}">Clear</a>
  @endif
</form>

@if($products->total() === 0)
  <div class="card empty">
    <b>{{ $filtered ? 'No products match these filters' : 'No products yet' }}</b>
    <p class="mu">{{ $filtered ? 'Try a different search or clear the filters.' : 'Add your first product.' }}</p>
    @if(!$filtered)
      <a class="btn primary" href="{{ route('admin.products.new') }}">Add product</a>
    @endif
  </div>
@else
  <div id="bulkbar" class="bulkbar card" style="display:none">
    <b id="bulk-count">0 selected</b>
    <button class="btn" type="button" onclick="bulkRun('publish')">Publish</button>
    <button class="btn" type="button" onclick="bulkRun('unpublish')">Unpublish</button>
    <button class="btn" type="button" onclick="bulkRun('archive')">Archive</button>
    @if($canDelete)
      <button class="btn danger" type="button" onclick="if(confirm('Delete selected products?')) bulkRun('delete')">Delete</button>
    @endif
    <button class="btn" type="button" onclick="clearSel()">Clear</button>
  </div>

  <p class="mu">{{ $products->total() }} product{{ $products->total() === 1 ? '' : 's' }}</p>
  <div class="card tcard">
    <table class="tbl ptable">
      <thead>
        <tr>
          <th><input type="checkbox" id="sel-all" aria-label="Select all"></th>
          <th>Product</th>
          <th>SKU</th>
          <th>Status</th>
          <th>Inventory</th>
          <th>Category</th>
          <th class="r">Price</th>
          <th>Created</th>
          <th class="r">Actions</th>
        </tr>
      </thead>
      <tbody>
        @foreach($products as $p)
          @php
            $live = $p->variants->where('enabled', true);
            $tracked = $live->where('track_stock', true);
            $prices = $live->pluck('price_pence');
            $stockTotal = $tracked->sum('stock');
            $stockState = $tracked->count() < $live->count() ? 'in' : ($tracked->count() === 0 ? 'untracked' : ($stockTotal === 0 ? 'out' : ($tracked->contains(fn($v) => $v->stock <= $v->low_stock_at) ? 'low' : 'in')));
            $img = $p->images->first()?->media;
            $skuLabel = $p->variants->count() > 1 ? $p->variants->count() . ' variants' : ($p->variants->first()?->sku ?: '—');
            $stockLabel = $tracked->count() ? "{$stockTotal} in stock" . ($p->variants->count() > 1 ? " ({$tracked->count()} variants)" : '') : 'Not tracked';
            $priceLabel = $prices->isEmpty() ? '—' : ($prices->min() === $prices->max() ? $gbp($prices->first()) : $gbp($prices->min()) . ' – ' . $gbp($prices->max()));
          @endphp
          <tr>
            <td><input type="checkbox" class="row-chk" value="{{ $p->id }}"></td>
            <td>
              <a href="{{ route('admin.products.edit', $p) }}" class="pcell">
                @if($img && $img->kind === 'image')
                  <img src="{{ $img->url }}" alt="{{ $p->title }}" width="44" height="44" loading="lazy">
                @else
                  <span class="noimg" aria-hidden="true">▢</span>
                @endif
                <span><b>{{ $p->title }}</b><br><small class="mu">/{{ $p->handle }}</small></span>
              </a>
            </td>
            <td>{{ $skuLabel }}</td>
            <td><span class="pill st-{{ strtolower($p->status) }}">{{ ucfirst(strtolower($p->status)) }}</span></td>
            <td><span class="stock {{ $stockState }}">{{ $stockLabel }}</span></td>
            <td>{{ $p->collections->pluck('title')->first() ?? 'None' }}</td>
            <td class="r">{{ $priceLabel }}</td>
            <td class="nowrap">{{ $p->created_at?->format('d M Y') }}</td>
            <td class="r nowrap">
              <a class="btn sm" href="{{ route('admin.products.edit', $p) }}">Edit</a>
              <button class="btn sm" type="button" onclick="dupProduct({{ $p->id }})">Duplicate</button>
              @if($canDelete)
                <button class="btn sm danger" type="button" onclick="delProduct({{ $p->id }}, @js($p->title))">Delete</button>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  <nav class="pager row between" aria-label="Pagination">
    @if($products->onFirstPage()) <span></span> @else <a class="btn" href="{{ $products->previousPageUrl() }}">← Previous</a> @endif
    <span class="mu">Page {{ $products->currentPage() }} of {{ $products->lastPage() }}</span>
    @if($products->hasMorePages()) <a class="btn" href="{{ $products->nextPageUrl() }}">Next →</a> @else <span></span> @endif
  </nav>
@endif
@endsection

@push('scripts')
<script>
  const chks = () => Array.from(document.querySelectorAll('.row-chk'));
  function syncBulk() {
    const ids = chks().filter(c => c.checked).map(c => c.value);
    const bar = document.getElementById('bulkbar');
    if (!bar) return;
    bar.style.display = ids.length ? 'flex' : 'none';
    document.getElementById('bulk-count').textContent = ids.length + ' selected';
  }
  document.getElementById('sel-all')?.addEventListener('change', e => {
    chks().forEach(c => c.checked = e.target.checked);
    syncBulk();
  });
  chks().forEach(c => c.addEventListener('change', syncBulk));
  function clearSel() {
    chks().forEach(c => c.checked = false);
    const sa = document.getElementById('sel-all');
    if (sa) sa.checked = false;
    syncBulk();
  }
  async function bulkRun(action) {
    const ids = chks().filter(c => c.checked).map(c => c.value);
    if (!ids.length) return;
    try {
      await api('/api/admin/products/bulk', 'POST', { ids, action });
      location.reload();
    } catch (e) { showToast(e.message, 'err'); }
  }
  async function dupProduct(id) {
    try {
      const r = await api('/api/admin/products/' + id + '/duplicate', 'POST');
      location.href = '/admin/products/' + r.id;
    } catch (e) { showToast(e.message, 'err'); }
  }
  async function delProduct(id, title) {
    if (!confirm('Delete "' + title + '"?')) return;
    try {
      await api('/api/admin/products/' + id, 'DELETE');
      location.reload();
    } catch (e) { showToast(e.message, 'err'); }
  }
</script>
@endpush
