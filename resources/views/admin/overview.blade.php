@extends('admin.layout')
@section('title', 'Overview | VALEVOIR Admin')

@section('content')
@php $gbp = fn (int $p) => '£' . number_format($p / 100, 2); @endphp
<div class="row between wrap">
  <h1 class="page-title">Overview</h1>
  <form class="row wrap gap" method="GET" action="{{ route('admin.overview') }}">
    <select name="range" aria-label="Date range">
      @foreach($ranges as $k => $label)
        <option value="{{ $k }}" {{ $rangeKey === $k ? 'selected' : '' }}>{{ $label }}</option>
      @endforeach
    </select>
    <input type="date" name="from" value="{{ $from }}" aria-label="From date">
    <input type="date" name="to" value="{{ $to }}" aria-label="To date">
    <button class="btn" type="submit">Apply</button>
  </form>
</div>

<div class="grid stats">
  <div class="card stat">
    <span class="mu">Total sales</span>
    <b>{{ $gbp($salesPence) }}</b>
    <small class="mu">Excludes cancelled and refunded</small>
  </div>
  <div class="card stat">
    <span class="mu">Total orders</span>
    <b>{{ number_format($ordersCount) }}</b>
    <small class="mu">Excludes cancelled and refunded</small>
  </div>
  <div class="card stat">
    <span class="mu">Pending</span>
    <b>{{ number_format($pending) }}</b>
  </div>
  <div class="card stat">
    <span class="mu">Processing</span>
    <b>{{ number_format($processing) }}</b>
    <small class="mu">Confirmed, processing, dispatched</small>
  </div>
  <div class="card stat">
    <span class="mu">Completed</span>
    <b>{{ number_format($completed) }}</b>
    <small class="mu">Delivered</small>
  </div>
  <div class="card stat">
    <span class="mu">Cancelled</span>
    <b>{{ number_format($cancelled) }}</b>
  </div>
  <div class="card stat">
    <span class="mu">Products</span>
    <b>{{ number_format($productsCount) }}</b>
  </div>
  <div class="card stat {{ $lowStockCount > 0 ? 'warn' : '' }}">
    <span class="mu">Low-stock variants</span>
    <b>{{ number_format($lowStockCount) }}</b>
  </div>
</div>

<section class="card">
  <h2>Revenue</h2>
  @php
    $max = max(1, ...array_column($series, 'pence'));
    $totalRev = array_sum(array_column($series, 'pence'));
    $W = 640; $H = 180;
    $count = max(1, count($series));
    $gap = $count > 45 ? 1 : 3;
    $bw = max(2, ($W - $gap * ($count - 1)) / $count);
  @endphp
  <figure class="chart">
    <svg viewBox="0 0 {{ $W }} {{ $H + 2 }}" role="img" preserveAspectRatio="none">
      @foreach($series as $i => $d)
        @php $h = (int) round(($d['pence'] / $max) * $H); @endphp
        <rect x="{{ $i * ($bw + $gap) }}" y="{{ $H - $h }}" width="{{ $bw }}" height="{{ max($h, $d['pence'] ? 1 : 0) }}" class="bar">
          <title>{{ $d['day'] }}: {{ $gbp($d['pence']) }}</title>
        </rect>
      @endforeach
      <line x1="0" x2="{{ $W }}" y1="{{ $H }}" y2="{{ $H }}" class="axis"></line>
    </svg>
    <figcaption class="mu row between">
      <span>{{ $series[0]['day'] ?? '' }}</span>
      <span>Peak day: {{ $gbp($totalRev === 0 ? 0 : $max) }}</span>
      <span>{{ $series[count($series) - 1]['day'] ?? '' }}</span>
    </figcaption>
  </figure>
</section>

<div class="grid two">
  <section class="card">
    <h2>Recent orders</h2>
    @if($recentOrders->isEmpty())
      <p class="empty-line mu">No orders yet. They appear here once customers check out.</p>
    @else
      <table class="tbl">
        <thead>
          <tr><th>Order</th><th>Customer</th><th>Status</th><th>Payment</th><th class="r">Total</th></tr>
        </thead>
        <tbody>
          @foreach($recentOrders as $o)
            <tr>
              <td>
                <a href="{{ route('admin.orders.show', $o) }}"><b>{{ $o->ref() }}</b></a><br>
                <small class="mu">{{ $o->created_at?->format('d M Y, H:i') }}</small>
              </td>
              <td>#{{ $o->customer_id }}</td>
              <td><span class="pill os-{{ strtolower($o->status) }}">{{ strtolower($o->status) }}</span></td>
              <td><span class="pill pay-{{ strtolower($o->payment_status) }}">{{ strtolower(str_replace('_', ' ', $o->payment_status)) }}</span></td>
              <td class="r">{{ $gbp($o->total_pence) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  </section>

  <section class="card">
    <h2>Best-selling products</h2>
    @if($bestSelling->isEmpty())
      <p class="empty-line mu">No sales in this period.</p>
    @else
      <table class="tbl">
        <thead><tr><th>Product</th><th class="r">Units</th><th class="r">Revenue</th></tr></thead>
        <tbody>
          @foreach($bestSelling as $b)
            <tr>
              <td>{{ $b->title }}<br><small class="mu">{{ $b->sku }}</small></td>
              <td class="r">{{ number_format($b->qty) }}</td>
              <td class="r">{{ $gbp((int) $b->revenue) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  </section>
</div>

<section class="card">
  <h2>Recent customer activity</h2>
  @if($customers->isEmpty())
    <p class="empty-line mu">No customers yet.</p>
  @else
    <table class="tbl">
      <thead><tr><th>Customer</th><th>Joined</th><th class="r">Orders</th></tr></thead>
      <tbody>
        @foreach($customers as $c)
          <tr>
            <td>#{{ $c->id }}</td>
            <td>{{ $c->created_at?->format('d M Y, H:i') }}</td>
            <td class="r">{{ number_format($c->orders_count) }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</section>
@endsection
