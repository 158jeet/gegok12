@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Verified knowledge source</span></div></div><a class="tg-btn" href="{{ route('tagore.knowledge.index') }}">Back to search</a></header>
<section class="tg-hero"><div><span class="tg-eyebrow">Citation #{{ $document->id }} · {{ ucfirst($document->audience) }} audience · v{{ $document->version }}</span><h1>{{ $document->title }}</h1><p>{{ ucfirst($document->category) }} · Updated {{ \Carbon\Carbon::parse($document->updated_at)->format('d M Y, h:i A') }}</p></div></section>
<section class="tg-card"><div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $document->body }}</div></section>
</div></div>
@endsection