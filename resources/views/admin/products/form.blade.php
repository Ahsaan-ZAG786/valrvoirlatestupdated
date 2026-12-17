@extends('admin.layout')
@section('title', ($isNew ? 'Add product' : ($initial['title'] ?: 'Edit product')) . ' | VALEVOIR Admin')

@section('content')
<form id="pform" class="pform" onsubmit="event.preventDefault(); saveProduct('save');">
  <div class="row between wrap bar">
    <div>
      <a href="{{ route('admin.products') }}" class="mu">← Products</a>
      <h1 class="page-title" style="margin:0">{{ $isNew ? 'Add product' : ($initial['title'] ?: 'Edit product') }}</h1>
    </div>
    <div class="row gap wrap">
      @if(!$isNew && $canDelete)
        <button type="button" class="btn danger" onclick="deleteThisProduct()">Delete</button>
      @endif
      <a href="{{ route('admin.products') }}" class="btn">Cancel</a>
      <button type="button" class="btn" onclick="saveProduct('draft')">Save as draft</button>
      <button type="submit" class="btn primary">{{ $isNew ? 'Save product' : 'Save changes' }}</button>
    </div>
  </div>

  <nav class="anchors" aria-label="Sections">
    <a href="#sec-general">General</a>
    <a href="#sec-media">Media</a>
    <a href="#sec-pricing">Pricing</a>
    <a href="#sec-inventory">Inventory</a>
    <a href="#sec-seo">SEO</a>
    <a href="#sec-status">Status</a>
  </nav>

  <div id="perr" class="card alert" style="display:none" role="alert"></div>

  <section class="card" id="sec-general">
    <h2>General information</h2>
    <div class="stack">
      <label>Title <input id="pf-title" required maxlength="200" value="{{ $initial['title'] }}"></label>
      <label>Description (HTML) <textarea id="pf-desc" rows="5">{{ $initial['descriptionHtml'] }}</textarea></label>
      <div class="two-col">
        <label>Product type <input id="pf-type" maxlength="100" value="{{ $initial['productType'] }}" placeholder="e.g. Heated airer"></label>
        <label>Vendor / brand <input id="pf-vendor" maxlength="100" value="{{ $initial['vendor'] }}"></label>
      </div>
      <div>
        <span class="lbl">Collections (categories)</span>
        <div class="checks">
          @foreach($collections as $c)
            <label class="check">
              <input type="checkbox" class="pf-col" value="{{ $c->id }}" {{ in_array((string) $c->id, $initial['collectionIds'], true) ? 'checked' : '' }}>
              {{ $c->title }}
            </label>
          @endforeach
        </div>
      </div>
      <label>Tags <small class="mu">(comma separated)</small>
        <input id="pf-tags" value="{{ implode(', ', $initial['tags']) }}" placeholder="e.g. heated, airer">
      </label>
    </div>
  </section>

  <section class="card" id="sec-media">
    <h2>Media</h2>
    <div class="drop">
      <input type="file" id="media-upload" multiple accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" hidden>
      <button type="button" class="btn" onclick="document.getElementById('media-upload').click()">Upload images or video</button>
      <span class="mu"> JPG, PNG, WebP, GIF, MP4, WebM</span>
    </div>
    <ul class="media-grid" id="media-grid"></ul>
  </section>

  @php $v0 = $initial['variants'][0] ?? []; @endphp
  <section class="card" id="sec-pricing">
    <h2>Pricing &amp; Variants</h2>
    <div id="single-price" class="three-col">
      <label>Selling price (£) <input id="v0-price" value="{{ $v0['price'] ?? '0.00' }}" required></label>
      <label>Compare-at price (£) <input id="v0-compare" value="{{ $v0['compareAt'] ?? '' }}"></label>
      <label>Cost per item (£) <input id="v0-cost" value="{{ $v0['cost'] ?? '' }}"></label>
    </div>
    <div id="variants-list" style="margin-top:14px"></div>
  </section>

  <section class="card" id="sec-inventory">
    <h2>Inventory</h2>
    <div class="stack">
      <div class="two-col">
        <label>SKU <input id="v0-sku" maxlength="64" value="{{ $v0['sku'] ?? '' }}"></label>
        <label>Barcode <input id="v0-barcode" maxlength="64" value="{{ $v0['barcode'] ?? '' }}"></label>
      </div>
      <label class="check"><input type="checkbox" id="pf-track" {{ $initial['trackStock'] ? 'checked' : '' }}> Track inventory</label>
      <div class="two-col">
        <label>Available quantity <input type="number" min="0" id="v0-stock" value="{{ $v0['stock'] ?? 0 }}"></label>
        <label>Low-stock threshold <input type="number" min="0" id="pf-low" value="{{ $initial['lowStockAt'] }}"></label>
      </div>
      <label class="check"><input type="checkbox" id="pf-backorder" {{ $initial['allowBackorder'] ? 'checked' : '' }}> Allow purchase when out of stock</label>
    </div>
  </section>

  <section class="card" id="sec-seo">
    <h2>Search engine listing</h2>
    <div class="stack">
      <label>Page title <input id="pf-seo-title" maxlength="70" value="{{ $initial['seoTitle'] }}"></label>
      <label>Meta description <textarea id="pf-seo-desc" rows="3" maxlength="320">{{ $initial['seoDescription'] }}</textarea></label>
      <label>URL handle <input id="pf-handle" maxlength="100" value="{{ $initial['handle'] }}"></label>
    </div>
  </section>

  <section class="card" id="sec-status">
    <h2>Product status</h2>
    <div class="status-opts">
      @foreach([['ACTIVE', 'Active', 'Visible on the storefront.'], ['DRAFT', 'Draft', 'Hidden from the storefront.'], ['ARCHIVED', 'Archived', 'Hidden and kept for records.']] as [$val, $lbl, $hint])
        <label class="opt-card {{ $initial['status'] === $val ? 'on' : '' }}">
          <input type="radio" name="pf-status" value="{{ $val }}" {{ $initial['status'] === $val ? 'checked' : '' }}>
          <b>{{ $lbl }}</b>
          <span class="mu">{{ $hint }}</span>
        </label>
      @endforeach
    </div>
  </section>
</form>
@endsection

@push('scripts')
<script>
  const INIT = @json($initial);
  let mediaItems = [...(INIT.media || [])];
  let variants = [...(INIT.variants || [])];

  function renderMedia() {
    const g = document.getElementById('media-grid');
    if (!mediaItems.length) {
      g.innerHTML = '<li class="mu" style="grid-column:1/-1">No media uploaded yet.</li>';
      return;
    }
    g.innerHTML = mediaItems.map((m, i) => `
      <li class="tile">
        ${i === 0 ? '<span class="feat">Featured</span>' : ''}
        ${m.kind === 'video' ? `<video src="${m.url}" muted></video>` : `<img src="${m.url}" alt="">`}
        <input class="alt" placeholder="Alt text" value="${m.alt || ''}" oninput="mediaItems[${i}].alt = this.value">
        <div class="tile-btns">
          <button type="button" class="danger" onclick="mediaItems.splice(${i},1);renderMedia()">Remove</button>
        </div>
      </li>
    `).join('');
  }

  function renderVariants() {
    const wrap = document.getElementById('variants-list');
    if (variants.length <= 1) {
      wrap.innerHTML = '';
      return;
    }
    document.getElementById('single-price').style.display = 'none';
    wrap.innerHTML = `<table class="tbl vtable">
      <thead><tr><th>On</th><th>Variant</th><th>Price (£)</th><th>Compare (£)</th><th>SKU</th><th>Stock</th></tr></thead>
      <tbody>${variants.map((v, i) => `
        <tr>
          <td><input type="checkbox" ${v.enabled ? 'checked' : ''} onchange="variants[${i}].enabled=this.checked"></td>
          <td>${v.title}</td>
          <td><input class="sm" value="${v.price}" oninput="variants[${i}].price=this.value"></td>
          <td><input class="sm" value="${v.compareAt || ''}" oninput="variants[${i}].compareAt=this.value"></td>
          <td><input class="md" value="${v.sku || ''}" oninput="variants[${i}].sku=this.value"></td>
          <td><input class="xs" type="number" min="0" value="${v.stock}" oninput="variants[${i}].stock=Number(this.value)||0"></td>
        </tr>
      `).join('')}</tbody>
    </table>`;
  }

  document.getElementById('media-upload').addEventListener('change', async function () {
    if (!this.files.length) return;
    const fd = new FormData();
    Array.from(this.files).slice(0, 10).forEach(f => fd.append('files[]', f));
    try {
      const r = await api('/api/admin/media', 'POST', fd);
      (r.results || []).forEach(x => {
        if (x.id) mediaItems.push({ mediaId: x.id, url: x.url, kind: x.kind, alt: '' });
        else if (x.error) showToast(x.name + ': ' + x.error, 'err');
      });
      renderMedia();
    } catch (e) { showToast(e.message, 'err'); }
    this.value = '';
  });

  async function saveProduct(kind) {
    const errEl = document.getElementById('perr');
    errEl.style.display = 'none';
    if (variants.length <= 1) {
      variants[0] = {
        ...variants[0],
        title: variants[0]?.title || 'Default',
        price: document.getElementById('v0-price').value.trim(),
        compareAt: document.getElementById('v0-compare').value.trim(),
        cost: document.getElementById('v0-cost').value.trim(),
        sku: document.getElementById('v0-sku').value.trim(),
        barcode: document.getElementById('v0-barcode').value.trim(),
        stock: Math.max(0, Number(document.getElementById('v0-stock').value) || 0),
        enabled: true,
      };
    }
    const status = kind === 'draft'
      ? 'DRAFT'
      : document.querySelector('input[name="pf-status"]:checked').value;

    const body = {
      title: document.getElementById('pf-title').value.trim(),
      descriptionHtml: document.getElementById('pf-desc').value,
      productType: document.getElementById('pf-type').value.trim(),
      vendor: document.getElementById('pf-vendor').value.trim(),
      tags: document.getElementById('pf-tags').value.split(',').map(s => s.trim()).filter(Boolean),
      collectionIds: Array.from(document.querySelectorAll('.pf-col:checked')).map(c => c.value),
      options: INIT.options || [],
      variants,
      media: mediaItems.map(m => ({ mediaId: m.mediaId, alt: m.alt || '' })),
      trackStock: document.getElementById('pf-track').checked,
      lowStockAt: Math.max(0, Number(document.getElementById('pf-low').value) || 0),
      allowBackorder: document.getElementById('pf-backorder').checked,
      physical: true,
      weightUnit: 'kg',
      dims: { unit: 'cm' },
      seoTitle: document.getElementById('pf-seo-title').value.trim(),
      seoDescription: document.getElementById('pf-seo-desc').value.trim(),
      handle: document.getElementById('pf-handle').value.trim().toLowerCase(),
      status,
    };

    try {
      if ({{ $isNew ? 'true' : 'false' }}) {
        const r = await api('/api/admin/products', 'POST', body);
        location.href = '/admin/products/' + r.id;
      } else {
        await api('/api/admin/products/' + INIT.id, 'PATCH', body);
        showToast(kind === 'draft' ? 'Saved as draft.' : 'Changes saved.');
        setTimeout(() => location.reload(), 400);
      }
    } catch (e) {
      errEl.textContent = e.message;
      errEl.style.display = 'block';
      showToast(e.message, 'err');
    }
  }

  async function deleteThisProduct() {
    if (!confirm('Delete this product permanently?')) return;
    try {
      await api('/api/admin/products/' + INIT.id, 'DELETE');
      location.href = '/admin/products';
    } catch (e) { showToast(e.message, 'err'); }
  }

  renderMedia();
  renderVariants();
</script>
@endpush
