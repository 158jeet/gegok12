@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261209-communication-preferences1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>Tagore ERP</strong><span>Communication preferences</span></div></div><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
  @if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
  <section class="tg-hero"><div><span class="tg-eyebrow">Your privacy choices</span><h1>Marketing communication consent</h1><p>Marketing messages are sent only where you have explicitly opted in for the institution and channel. Transactional notices such as fee receipts, attendance alerts and essential school operations are managed separately.</p></div></section>
  @foreach($institutions as $institution)
    <section class="tg-card" style="margin-top:16px"><h2>{{ $institution->display_name }}</h2>
      <div class="tg-grid">
        @foreach(['email'=>'Email','sms'=>'SMS','whatsapp'=>'WhatsApp','push'=>'App notifications'] as $channel=>$label)
          @php $preference = $preferences->get($institution->id.':'.$channel); $status = $preference->status ?? 'not_recorded'; @endphp
          <form class="tg-module tg-form" method="POST" action="{{ route('tagore.communication.preferences.update') }}">
            @csrf
            <input type="hidden" name="institution_id" value="{{ $institution->id }}">
            <input type="hidden" name="channel" value="{{ $channel }}">
            <strong>{{ $label }}</strong>
            <p class="muted">Current status: {{ str_replace('_', ' ', ucfirst($status)) }}</p>
            <label class="tg-field"><span>Marketing messages</span><select name="consent" required><option value="0" @selected($status !== 'opted_in')>No — keep opted out</option><option value="1" @selected($status === 'opted_in')>Yes — I explicitly consent</option></select></label>
            <button class="tg-btn primary" type="submit">Save preference</button>
          </form>
        @endforeach
      </div>
    </section>
  @endforeach
  <p class="muted" style="margin-top:18px">Every change is recorded with a timestamp and an immutable preference event. You can withdraw consent at any time. Withdrawing marketing consent does not disable essential transactional school messages.</p>
</div></div>
@endsection
