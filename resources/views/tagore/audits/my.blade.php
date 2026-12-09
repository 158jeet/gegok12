@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261207-my-audits-evidence' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.dashboard') }}"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group"><div><strong>Tagore ERP</strong><span>My operational audits</span></div></a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><span class="tg-eyebrow">Assigned work</span><h1>My operational audits</h1><p>Complete every required control and submit it for independent review. Attach supporting images or PDF records where available. System-derived evidence cannot be self-attested.</p></section>
@forelse($instances as $instance)
<section class="tg-card"><div class="tg-section-head"><div><h2>{{ $instance->title }}</h2><p>{{ $instance->template_code }} · Due {{ $instance->due_at }} · {{ strtoupper($instance->status) }}</p></div></div>
@if(in_array($instance->status, ['pending', 'overdue'], true))
<form method="POST" enctype="multipart/form-data" action="{{ route('tagore.audits.submit',$instance->id) }}">@csrf
<div class="tg-grid">
@foreach($instance->controls as $index=>$control)
<label class="tg-field"><span>{{ $control['label'] ?? $control['key'] }} @if(($control['required'] ?? true) !== false)<strong>*</strong>@endif</span>
<textarea name="responses[{{ $index }}][value]" rows="2" maxlength="10000" placeholder="Enter the evidence or result" @if(($control['required'] ?? true) !== false) required @endif></textarea>
<input type="hidden" name="responses[{{ $index }}][control_key]" value="{{ $control['key'] }}">
<input type="hidden" name="responses[{{ $index }}][evidence_class]" value="{{ $control['evidence_class'] ?? 'C' }}">
<small>Evidence class {{ $control['evidence_class'] ?? 'C' }} · Optional supporting JPG, PNG or PDF (max 10 MB)</small>
<input type="file" name="responses[{{ $index }}][evidence]" accept=".jpg,.jpeg,.png,.pdf, image/jpeg,image/png,application/pdf">
</label>
@endforeach
</div><button class="tg-btn primary" type="submit">Submit audit for review</button></form>
@else
<div class="tg-alert {{ $instance->status === 'failed' ? 'danger' : 'success' }}">
<strong>{{ strtoupper(str_replace('_', ' ', $instance->status)) }}</strong>
@if($instance->submitted_at) · Submitted {{ $instance->submitted_at }} @endif
@if($instance->verified_at) · Reviewed {{ $instance->verified_at }} @endif
<p>This audit is read-only after submission. The assigned reviewer records the independent verification result in the audit history.</p>
</div>
@endif
</section>
@empty<section class="tg-card"><h2>No audits assigned</h2><p>There are no pending operational audits assigned to your account.</p></section>@endforelse
</div></div>
@endsection
