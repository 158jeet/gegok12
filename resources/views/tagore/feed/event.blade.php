@extends('layouts.app')

@section('base-content')
<section class="tg-card" style="max-width:920px;margin:24px auto;padding:24px">
    <a href="{{ url()->previous() }}" class="tg-btn" style="display:inline-flex;margin-bottom:18px;text-decoration:none">← Back</a>
    <span class="tg-eyebrow">{{ $event->category ?: 'School event' }}</span>
    <h1 style="margin:8px 0 6px;color:#17243a;font-size:26px">{{ $event->title }}</h1>
    <p style="margin:0 0 20px;color:#718096;font-size:12px">{{ $event->start_date ? \Illuminate\Support\Carbon::parse($event->start_date)->format('d M Y') : 'School event' }}@if($event->end_date) – {{ \Illuminate\Support\Carbon::parse($event->end_date)->format('d M Y') }}@endif @if($event->location) · {{ $event->location }}@endif</p>
    @if($mediaUrl)<img src="{{ $mediaUrl }}" alt="{{ $event->title }}" style="display:block;max-width:100%;max-height:520px;object-fit:contain;border-radius:12px;margin-bottom:20px">@endif
    <div style="color:#344256;font-size:15px;line-height:1.8;white-space:pre-wrap">{{ $event->description }}</div>
    @if($externalUrl)<p style="margin-top:20px"><a class="tg-btn primary" href="{{ $externalUrl }}" target="_blank" rel="noopener noreferrer">Open original social post ↗</a></p>@endif
</section>
@endsection
