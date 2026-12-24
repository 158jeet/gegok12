@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261224-parent-calendar1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>Family calendar</span></div></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a><a class="tg-btn primary" href="{{ route('tagore.parent.calendar') }}">Refresh</a></div></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">Academics &amp; school life</span><h1>School calendar &amp; events</h1><p>Published school-wide events and class events for your linked children.</p></div></section>
  @if($events->isEmpty())
    <section class="tg-card"><div class="tg-empty"><strong>No published events yet</strong><span>School and class events will appear here when published by the institution.</span></div></section>
  @else
    <section class="tg-card">
      <div class="tg-section-head"><div><h2>Upcoming &amp; past events</h2><p>{{ $events->count() }} published event(s) across your children's schools</p></div></div>
      <div class="tg-table-wrap"><table class="tg-table"><thead><tr><th>Event</th><th>School</th><th>Date</th><th>Category</th><th>Location</th><th>Audience</th></tr></thead><tbody>
      @foreach($events as $event)
        <tr><td><strong>{{ $event->title }}</strong>@if($event->description)<small>{{ \Illuminate\Support\Str::limit(strip_tags($event->description),180) }}</small>@endif</td><td>{{ $event->institution }}</td><td>{{ $event->start_date ? \Carbon\Carbon::parse($event->start_date)->format('d M Y, h:i A') : 'Date to be announced' }}@if($event->end_date)<small>Until {{ \Carbon\Carbon::parse($event->end_date)->format('d M Y, h:i A') }}</small>@endif</td><td>{{ ucfirst($event->category ?: 'General') }}</td><td>{{ $event->location ?: '—' }}</td><td>{{ $event->select_type === 'class' ? 'Your child\'s class' : 'School-wide' }}</td></tr>
        @if($event->photos->isNotEmpty())
          <tr><td colspan="6"><div style="display:flex;flex-wrap:wrap;gap:12px">@foreach($event->photos as $photo)<figure style="margin:0;max-width:180px"><img src="{{ \Illuminate\Support\Facades\Storage::url($photo->path) }}" alt="{{ $event->title }}" loading="lazy" style="width:180px;height:120px;object-fit:cover;border-radius:10px"><figcaption><small>{{ $event->title }}</small></figcaption></figure>@endforeach</div></td></tr>
        @endif
      @endforeach
      </tbody></table></div>
    </section>
  @endif
</div></div>
@endsection
