@extends('layouts.app')

@section('base-content')
<section class="tg-card" style="max-width:920px;margin:24px auto;padding:24px">
    <a href="{{ url()->previous() }}" class="tg-btn" style="display:inline-flex;margin-bottom:18px;text-decoration:none">← Back</a>
    <span class="tg-eyebrow">{{ $post->group_name ?: 'Tagore community update' }}</span>
    <h1 style="margin:8px 0 6px;color:#17243a;font-size:26px">{{ $post->title ?: 'Campus update' }}</h1>
    <p style="margin:0 0 20px;color:#718096;font-size:12px">{{ $post->institution_name }} · {{ $post->created_at ? \Illuminate\Support\Carbon::parse($post->created_at)->format('d M Y, h:i A') : '' }}</p>
    @if($post->attachment_path)
        <img src="{{ asset('storage/'.$post->attachment_path) }}" alt="" style="display:block;max-width:100%;max-height:520px;object-fit:contain;border-radius:12px;margin-bottom:20px">
    @endif
    <div style="color:#344256;font-size:15px;line-height:1.8;white-space:pre-wrap">{{ $post->body }}</div>
</section>
@endsection
