@extends('admin.layout')
@section('title', 'Orders')
@section('content')
<h1 class="page-title">Orders</h1>
<section class="card">
@forelse($orders as $order)
<p><a class="btn sm" href="{{ route('admin.orders.show', $order) }}">{{ $order->ref() }}</a>
<span class="pill">{{ $order->status }}</span> <span class="pill">{{ $order->payment_status }}</span>
£{{ number_format($order->total_pence / 100, 2) }}</p>
@empty
<p>No orders yet.</p>
@endforelse
{{ $orders->links() }}
</section>
@endsection
