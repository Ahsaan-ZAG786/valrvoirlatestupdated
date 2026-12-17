@extends('admin.layout')
@section('title', 'Order details')
@section('content')
<a href="{{ route('admin.orders') }}">← Orders</a>
<h1 class="page-title">Order details</h1>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:16px;overflow-wrap:anywhere">
@foreach($sections as $title => $fields)
<section class="card"><h2>{{ $title }}</h2><dl>
@foreach($fields as $label => $value)
<dt class="mu">{{ $label }}</dt>
<dd style="margin:4px 0 14px" @class(['pill' => str_contains(strtolower($label), 'status')])>{{ filled($value) ? $value : 'Not available' }}</dd>
@endforeach
</dl></section>
@endforeach
<section class="card"><h2>Items</h2>
@forelse($items as $item)
<p>{{ $item->title }} · {{ $item->quantity }} × {{ $money($item->price_pence) }}</p>
@empty
<p>Not available</p>
@endforelse
</section></div>
    <div class="card stack" aria-label="Order actions">
      <h2>Actions</h2>

      @if(!$closed && count($nextStatuses) > 0)
        <form method="POST" action="{{ route('admin.orders.action', $order->id) }}" class="row gap">
          @csrf
          <input type="hidden" name="action" value="set_status">
          <select name="status" aria-label="New status" class="grow">
            @foreach($nextStatuses as $ns)
              <option value="{{ $ns }}">{{ $statusLabels[$ns] ?? $ns }}</option>
            @endforeach
          </select>
          <button class="btn" type="submit">Update status</button>
        </form>
      @endif

      @if(!$closed)
        <div class="row gap wrap">
          @if($order->payment_status === 'PAID')
            @if($canMoney)
              <form method="POST" action="{{ route('admin.orders.action', $order->id) }}" style="margin:0">
                @csrf
                <input type="hidden" name="action" value="mark_unpaid">
                <button class="btn" type="submit">Mark as unpaid</button>
              </form>
            @endif
          @else
            <form method="POST" action="{{ route('admin.orders.action', $order->id) }}" style="margin:0">
              @csrf
              <input type="hidden" name="action" value="mark_paid">
              <button class="btn" type="submit">Mark as paid</button>
            </form>
          @endif

          <form method="POST" action="{{ route('admin.orders.action', $order->id) }}" style="margin:0">
            @csrf
            <input type="hidden" name="action" value="{{ $order->fulfilment === 'FULFILLED' ? 'mark_unfulfilled' : 'mark_fulfilled' }}">
            <button class="btn" type="submit">{{ $order->fulfilment === 'FULFILLED' ? 'Mark as unfulfilled' : 'Mark as fulfilled' }}</button>
          </form>
        </div>

        <div class="row gap wrap">
          @if($canCancel)
            <form method="POST" action="{{ route('admin.orders.action', $order->id) }}" style="margin:0" onsubmit="return confirm('Cancel this order and return items to stock?')">
              @csrf
              <input type="hidden" name="action" value="cancel">
              <button class="btn danger" type="submit">Cancel order</button>
            </form>
          @endif
          @if($canMoney && $canRefund)
            <form method="POST" action="{{ route('admin.orders.action', $order->id) }}" style="margin:0" onsubmit="return confirm('Mark this order as refunded?')">
              @csrf
              <input type="hidden" name="action" value="refund">
              <input type="hidden" name="restock" value="1">
              <button class="btn danger" type="submit">Mark as refunded</button>
            </form>
          @endif
        </div>

        <form method="POST" action="{{ route('admin.orders.action', $order->id) }}" class="stack">
          @csrf
          <input type="hidden" name="action" value="set_tracking">
          <span class="lbl">Tracking</span>
          <div class="two-col">
            <input name="carrier" value="{{ $order->carrier }}" maxlength="40" placeholder="Carrier">
            <input name="trackingNumber" value="{{ $order->tracking_number }}" maxlength="60" placeholder="Tracking number">
          </div>
          <button class="btn" type="submit">Save tracking</button>
        </form>
      @else
        <p class="mu">This order is {{ strtolower($statusLabels[$order->status] ?? $order->status) }}.</p>
      @endif
</div>
@endsection
