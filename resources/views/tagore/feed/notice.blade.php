@extends('layouts.app')

@section('base-content')
<section class="tg-card" style="max-width:920px;margin:24px auto;padding:24px">
    <a href="{{ url()->previous() }}" class="tg-btn" style="display:inline-flex;margin-bottom:18px;text-decoration:none">← Back</a>
    <span class="tg-eyebrow">School announcement · {{ ucfirst($notice->type) }}</span>
    <h1 style="margin:8px 0 6px;color:#17243a;font-size:26px">{{ $notice->title }}</h1>
    <p style="margin:0 0 20px;color:#718096;font-size:12px">Published {{ $notice->publish_date ? \Illuminate\Support\Carbon::parse($notice->publish_date)->format('d M Y') : 'by your school' }}@if($notice->expire_date) · Valid until {{ \Illuminate\Support\Carbon::parse($notice->expire_date)->format('d M Y') }}@endif</p>
    @if($attachmentUrl)
        <p><a class="tg-btn" href="{{ $attachmentUrl }}" target="_blank" rel="noopener">Open attachment ↗</a></p>
    @endif
    <div style="color:#344256;font-size:15px;line-height:1.8;white-space:pre-wrap">{{ $notice->description }}</div>
</section>
@endsection
