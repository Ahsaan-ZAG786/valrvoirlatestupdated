@extends('admin.layout')
@section('title', 'Inventory | VALEVOIR Admin')

@section('content')
<div class="row between wrap">
  <h1 class="page-title">Inventory</h1>
  <a class="btn" href="{{ route('admin.inventory.export') }}">Export stock report (CSV)</a>
</div>

<form class="card row wrap gap filters" method="GET" action="{{ route('admin.inventory') }}" role="search">
  <input name="q" value="{{ request('q') }}" placeholder="Search product, variant, SKU or barcode" class="grow">
  <select name="state" aria-label="Stock state">
    <option value="">All stock levels</option>
    <option value="in" {{ request('state') === 'in' ? 'selected' : '' }}>In stock</option>
    <option value="low" {{ request('state') === 'low' ? 'selected' : '' }}>Low stock</option>
    <option value="out" {{ request('state') === 'out' ? 'selected' : '' }}>Out of stock</option>
  </select>
  <button class="btn" type="submit">Apply</button>
  @if($filtered)
    <a class="btn" href="{{ route('admin.inventory') }}">Clear</a>
  @endif
</form>

@if($variants->total() === 0)
  <div class="card empty">
    <b>{{ $filtered ? 'Nothing matches these filters' : 'No products yet' }}</b>
    <p class="mu">{{ $filtered ? 'Try different filters.' : 'Add products first, then manage their stock here.' }}</p>
  </div>
@else
  <p class="mu">{{ $variants->total() }} variant{{ $variants->total() === 1 ? '' : 's' }}</p>
  <div class="card tcard">
    <table class="tbl ptable">
      <thead>
        <tr>
          <th>Product</th>
          <th>SKU</th>
          <th>Status</th>
          <th class="r">Stock</th>
          <th class="r">Alert at</th>
          <th>State</th>
          <th class="r">Actions</th>
        </tr>
      </thead>
      <tbody>
        @foreach($variants as $v)
          @php
            $state = !$v->track_stock ? 'untracked' : ($v->stock <= 0 ? 'out' : ($v->stock <= $v->low_stock_at ? 'low' : 'in'));
            $stateLabel = ['in' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock', 'untracked' => 'Not tracked'][$state];
            $varLabel = preg_match('/^default/i', $v->title) ? '' : $v->title;
          @endphp
          <tr>
            <td>
              <a href="{{ route('admin.products.edit', $v->product_id) }}"><b>{{ $v->product->title ?? '' }}</b></a>
              @if($varLabel)<br><small class="mu">{{ $varLabel }}</small>@endif
            </td>
            <td>{{ $v->sku ?: '—' }}</td>
            <td><span class="pill st-{{ strtolower($v->product->status ?? 'draft') }}">{{ strtolower($v->product->status ?? 'draft') }}</span></td>
            <td class="r"><b>{{ $v->track_stock ? $v->stock : '—' }}</b></td>
            <td class="r">{{ $v->track_stock ? $v->low_stock_at : '—' }}</td>
            <td><span class="stock {{ $state }}">{{ $stateLabel }}</span></td>
            <td class="r nowrap">
              <button class="btn sm" type="button" {{ $v->track_stock ? '' : 'disabled' }} onclick="openAdjust({{ $v->id }}, @js($v->product->title . ($varLabel ? ' – ' . $varLabel : '')), {{ $v->stock }})">Adjust</button>
              <button class="btn sm" type="button" onclick="openHistory({{ $v->id }}, @js($v->product->title . ($varLabel ? ' – ' . $varLabel : '')))">History</button>
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  <nav class="pager row between" aria-label="Pagination">
    @if($variants->onFirstPage()) <span></span> @else <a class="btn" href="{{ $variants->previousPageUrl() }}">← Previous</a> @endif
    <span class="mu">Page {{ $variants->currentPage() }} of {{ $variants->lastPage() }}</span>
    @if($variants->hasMorePages()) <a class="btn" href="{{ $variants->nextPageUrl() }}">Next →</a> @else <span></span> @endif
  </nav>
@endif

<div class="modal-bg" id="adj-modal" style="display:none">
  <div class="card modal">
    <h2 id="adj-title">Adjust stock</h2>
    <div class="modal-body stack">
      <p class="mu" style="margin:0">Current stock: <b id="adj-cur">0</b></p>
      <label>Change
        <select id="adj-mode">
          <option value="add">Add or subtract…</option>
          <option value="set">Set quantity to…</option>
        </select>
      </label>
      <label>Quantity <input id="adj-qty" type="number" value="0"></label>
      <label>Reason (optional) <input id="adj-note" maxlength="200" placeholder="e.g. Delivery from supplier"></label>
    </div>
    <div class="row gap modal-foot">
      <button class="btn" type="button" onclick="document.getElementById('adj-modal').style.display='none'">Cancel</button>
      <button class="btn primary" type="button" onclick="saveAdjust()">Save</button>
    </div>
  </div>
</div>

<div class="modal-bg" id="hist-modal" style="display:none">
  <div class="card modal">
    <h2 id="hist-title">Stock history</h2>
    <div class="modal-body" id="hist-body"></div>
    <div class="row gap modal-foot">
      <button class="btn" type="button" onclick="document.getElementById('hist-modal').style.display='none'">Close</button>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  let currentVariantId = null;
  function openAdjust(id, name, stock) {
    currentVariantId = id;
    document.getElementById('adj-title').textContent = 'Adjust stock: ' + name;
    document.getElementById('adj-cur').textContent = stock;
    document.getElementById('adj-qty').value = '0';
    document.getElementById('adj-note').value = '';
    document.getElementById('adj-modal').style.display = 'grid';
  }
  async function saveAdjust() {
    try {
      await api('/api/admin/inventory/adjust', 'POST', {
        variantId: currentVariantId,
        mode: document.getElementById('adj-mode').value,
        quantity: Number(document.getElementById('adj-qty').value),
        note: document.getElementById('adj-note').value,
      });
      location.reload();
    } catch (e) { showToast(e.message, 'err'); }
  }
  async function openHistory(id, name) {
    document.getElementById('hist-title').textContent = 'Stock history: ' + name;
    document.getElementById('hist-body').innerHTML = '<div class="skel" style="height:60px"></div>';
    document.getElementById('hist-modal').style.display = 'grid';
    try {
      const moves = await api('/api/admin/inventory/history?variantId=' + id);
      if (!moves.length) {
        document.getElementById('hist-body').innerHTML = '<p class="mu">No stock changes recorded yet.</p>';
        return;
      }
      document.getElementById('hist-body').innerHTML = '<ul class="hist">' + moves.map(m =>
        `<li><b class="${m.delta < 0 ? 'neg' : 'pos'}">${m.delta > 0 ? '+' + m.delta : m.delta}</b><span>${m.reason} ${m.order || ''} ${m.note ? ': ' + m.note : ''}</span><small class="mu">${new Date(m.at).toLocaleString()}</small></li>`
      ).join('') + '</ul>';
    } catch (e) { showToast(e.message, 'err'); }
  }
</script>
@endpush
