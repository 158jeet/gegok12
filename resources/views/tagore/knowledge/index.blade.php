@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Knowledge Assistant</span></div></div><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Permission-aware knowledge</span><h1>Knowledge assistant</h1><p>Search approved institutional guidance with source citations. Results are restricted by your role and institution; no external AI provider or student-record export is used.</p></div></section>
<section class="tg-card"><h2>Search the knowledge base</h2>
<form class="tg-form" method="GET" action="{{ route('tagore.knowledge.index') }}"><div class="tg-grid">
<label class="tg-field"><span>Institution</span><select name="institution_id">@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected($institution->id === $institutionId)>{{ $institution->display_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Question / keywords</span><input name="q" value="{{ $queryText }}" maxlength="200" placeholder="Fee policy, attendance, exam schedule…"></label>
</div><button class="tg-btn primary" type="submit">Search approved guidance</button></form>
@if($queryText !== '')<h3 style="margin-top:20px">Grounded sources ({{ $documents->count() }})</h3>
@if($documents->isEmpty())<p class="muted">No matching approved guidance was found in your permitted audience. Try different terms or ask the institution office to publish an approved article.</p>@endif
@foreach($documents as $document)<article class="tg-module" style="margin:12px 0"><div class="tg-section-head"><div><b>{{ $document->title }}</b><p>{{ ucfirst($document->category) }} · {{ ucfirst($document->audience) }} · v{{ $document->version }}</p></div><a class="tg-inline-link" href="{{ route('tagore.knowledge.show', $document->id) }}">Open citation #{{ $document->id }}</a></div><p>{{ $document->excerpt }}</p></article>@endforeach
@endif</section>
@if($manage)<section class="tg-card"><div class="tg-section-head"><div><h2>Publish approved guidance</h2><p>Use this knowledge base for policies, procedures and academic guidance. Student-specific information belongs in protected student records.</p></div></div>
<form class="tg-form" method="POST" action="{{ route('tagore.knowledge.store') }}">@csrf<div class="tg-grid">
<label class="tg-field"><span>Institution</span><select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected($institution->id === $institutionId)>{{ $institution->display_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Title</span><input name="title" required maxlength="190"></label>
<label class="tg-field"><span>Category</span><input name="category" required maxlength="80" placeholder="fees / academics / hostel / policy"></label>
<label class="tg-field"><span>Audience</span><select name="audience"><option value="public">All signed-in users</option><option value="parent">Parents</option><option value="student">Students</option><option value="staff">Staff</option><option value="leadership">Owner / Principal only</option></select></label>
<label class="tg-field" style="grid-column:1/-1"><span>Guidance content</span><textarea name="body" rows="8" minlength="20" maxlength="20000" required></textarea></label>
</div><button class="tg-btn primary" type="submit">Publish knowledge article</button></form></section>@endif
<p class="muted">Retrieval-only mode: results are cited source excerpts, not generated claims. Query audits retain a one-way query hash and result count, not the raw question.</p>
</div></div>
@endsection