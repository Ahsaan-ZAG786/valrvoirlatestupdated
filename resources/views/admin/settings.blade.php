@extends('admin.layout')
@section('title', 'Settings | VALEVOIR Admin')

@section('content')
<h1 class="page-title">Settings</h1>
<div class="stack" style="max-width:760px">
  @if(!$canEdit)
    <p class="card alert">Only an owner or admin can change settings. You can view them here.</p>
  @endif

  <section class="card">
    <h2>Store details</h2>
    <p class="mu">Shown on invoices.</p>
    <div class="stack">
      <label>Store name <input id="st-name" value="{{ $settings['store']['name'] ?? 'VALEVOIR' }}"></label>
      <div class="two-col">
        <label>Store email <input id="st-email" type="email" value="{{ $settings['store']['email'] ?? '' }}"></label>
        <label>Phone <input id="st-phone" value="{{ $settings['store']['phone'] ?? '' }}"></label>
      </div>
      <label>Business address <small class="mu">(one line per row)</small>
        <textarea id="st-addr" rows="4">{{ implode("\n", $settings['store']['addressLines'] ?? []) }}</textarea>
      </label>
      <label>Tax / company number <input id="st-tax" value="{{ $settings['store']['taxNumber'] ?? '' }}"></label>
    </div>
    <p><button class="btn primary" type="button" {{ $canEdit ? '' : 'disabled' }} onclick="saveStore()">Save</button></p>
  </section>

  <section class="card">
    <h2>Delivery</h2>
    <p class="mu">UK delivery charged on the storefront. Currency is GBP (£).</p>
    <div class="stack">
      <label>Delivery label <input id="del-label" value="{{ $settings['delivery']['label'] ?? 'UK delivery' }}"></label>
      <div class="two-col">
        <label>Delivery charge (£) <input id="del-flat" value="{{ number_format(($settings['delivery']['flatPence'] ?? 495) / 100, 2, '.', '') }}"></label>
        <label>Free delivery over (£) <input id="del-free" value="{{ $settings['delivery']['freeOverPence'] !== null ? number_format($settings['delivery']['freeOverPence'] / 100, 2, '.', '') : '' }}"></label>
      </div>
      <label class="check"><input id="del-never" type="checkbox" {{ $settings['delivery']['freeOverPence'] === null ? 'checked' : '' }}> Never offer free delivery</label>
    </div>
    <p><button class="btn primary" type="button" {{ $canEdit ? '' : 'disabled' }} onclick="saveDelivery()">Save</button></p>
  </section>

  <section class="card">
    <h2>Tax</h2>
    <div class="stack">
      <label class="check"><input id="tax-en" type="checkbox" {{ !empty($settings['tax']['enabled']) ? 'checked' : '' }}> Calculate tax on orders</label>
      <div class="two-col">
        <label>Tax name <input id="tax-label" value="{{ $settings['tax']['label'] ?? 'VAT' }}"></label>
        <label>Rate (%) <input id="tax-rate" value="{{ $settings['tax']['ratePercent'] ?? 0 }}"></label>
      </div>
      <label class="check"><input id="tax-inc" type="checkbox" {{ !empty($settings['tax']['pricesIncludeTax']) ? 'checked' : '' }}> Product prices already include tax</label>
    </div>
    <p><button class="btn primary" type="button" {{ $canEdit ? '' : 'disabled' }} onclick="saveTax()">Save</button></p>
  </section>

  <section class="card">
    <h2>Payment instructions</h2>
    <div class="stack">
      <label>Order confirmation message
        <textarea id="pay-inst" rows="3">{{ $settings['payment']['instructions'] ?? '' }}</textarea>
      </label>
    </div>
    <p><button class="btn primary" type="button" {{ $canEdit ? '' : 'disabled' }} onclick="savePayment()">Save</button></p>
  </section>
</div>
@endsection

@push('scripts')
<script>
  async function saveStore() {
    try {
      await api('/api/admin/settings/store', 'PUT', {
        name: document.getElementById('st-name').value,
        email: document.getElementById('st-email').value,
        phone: document.getElementById('st-phone').value,
        addressLines: document.getElementById('st-addr').value.split('\n').map(s => s.trim()).filter(Boolean),
        taxNumber: document.getElementById('st-tax').value,
      });
      showToast('Store details saved.');
    } catch (e) { showToast(e.message, 'err'); }
  }
  async function saveDelivery() {
    const never = document.getElementById('del-never').checked;
    const freeVal = document.getElementById('del-free').value;
    try {
      await api('/api/admin/settings/delivery', 'PUT', {
        label: document.getElementById('del-label').value,
        flatPence: Math.round(parseFloat(document.getElementById('del-flat').value || '0') * 100),
        freeOverPence: never || freeVal === '' ? null : Math.round(parseFloat(freeVal) * 100),
      });
      showToast('Delivery settings saved.');
    } catch (e) { showToast(e.message, 'err'); }
  }
  async function saveTax() {
    try {
      await api('/api/admin/settings/tax', 'PUT', {
        enabled: document.getElementById('tax-en').checked,
        label: document.getElementById('tax-label').value,
        ratePercent: parseFloat(document.getElementById('tax-rate').value || '0'),
        pricesIncludeTax: document.getElementById('tax-inc').checked,
      });
      showToast('Tax settings saved.');
    } catch (e) { showToast(e.message, 'err'); }
  }
  async function savePayment() {
    try {
      await api('/api/admin/settings/payment', 'PUT', {
        instructions: document.getElementById('pay-inst').value,
      });
      showToast('Payment instructions saved.');
    } catch (e) { showToast(e.message, 'err'); }
  }
</script>
@endpush
