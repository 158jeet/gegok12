@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261224-parent-gallery1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>Family gallery</span></div></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a><a class="tg-btn primary" href="{{ route('tagore.parent.gallery') }}">Refresh</a></div></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">School life &amp; memories</span><h1>School gallery</h1><p>Photographs from published school-wide and linked-class events across your children's institutions.</p></div></section>
  @if($photos->isEmpty())
    <section class="tg-card"><div class="tg-empty"><strong>No gallery photographs yet</strong><span>Photos from eligible school and class events will appear here when published.</span></div></section>
  @else
    <section class="tg-card">
      <div class="tg-section-head"><div><h2>Event photographs</h2><p>Only active events visible to your linked children are shown.</p></div><span class="tg-muted">{{ $photos->total() }} photos</span></div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px">
        @foreach($photos as $photo)
          <figure style="margin:0;min-width:0">
            <a href="{{ \Illuminate\Support\Facades\Storage::url($photo->path) }}" target="_blank" rel="noopener"><img src="{{ \Illuminate\Support\Facades\Storage::url($photo->path) }}" alt="{{ $photo->event_title }}" loading="lazy" style="width:100%;height:170px;object-fit:cover;border-radius:12px"></a>
            <figcaption style="padding:8px 2px"><strong>{{ $photo->event_title }}</strong><small style="display:block">{{ $photo->start_date ? \Carbon\Carbon::parse($photo->start_date)->format('d M Y') : 'School event' }} · {{ $photo->location ?: 'School campus' }}</small></figcaption>
          </figure>
        @endforeach
      </div>
      <div style="margin-top:16px">{{ $photos->links() }}</div>
    </section>
  @endif
</div></div>
@endsection
