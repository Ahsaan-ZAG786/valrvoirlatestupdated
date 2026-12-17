@extends('admin.layout')
@section('title', $title . ' | VALEVOIR Admin')

@section('content')
<h1 class="page-title">{{ $title }}</h1>
<div class="card empty">
  <b>Not built yet</b>
  <p class="mu">This section is planned for {{ $stage }}.</p>
</div>
@endsection
