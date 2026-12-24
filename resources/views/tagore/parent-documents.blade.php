@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261224-parent-documents1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>Family documents</span></div></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a><a class="tg-btn primary" href="{{ route('tagore.parent.documents') }}">Refresh</a></div></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">Family workspace</span><h1>Documents for your children</h1><p>Secure school records shared with your linked parent account.</p></div></section>
  <section class="tg-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
    <article class="tg-card"><span class="tg-muted">Linked children</span><h2>{{ $children->count() }}</h2></article>
    <article class="tg-card"><span class="tg-muted">Available documents</span><h2>{{ $documents->count() }}</h2></article>
  </section>
  <section class="tg-card">
    <div class="tg-section-head"><div><h2>Shared school records</h2><p>Only active documents belonging to your linked children and shared with parent accounts are listed.</p></div></div>
    @if($documents->isEmpty())
      <div class="tg-empty"><strong>No shared documents yet</strong><span>Documents released by the school for your linked children will appear here.</span></div>
    @else
      <div style="overflow-x:auto">
        <table class="tg-table" style="width:100%;min-width:620px">
          <thead><tr><th>Document</th><th>Child</th><th>School</th><th>Type</th><th>Updated</th><th></th></tr></thead>
          <tbody>
          @foreach($documents as $document)
            <tr>
              <td><strong>{{ $document->title }}</strong><div class="tg-muted">Version {{ $document->version ?: 1 }}</div></td>
              <td>{{ $document->student_name }}</td><td>{{ $document->institution }}</td>
              <td>{{ str($document->document_type ?: 'Record')->replace('_',' ')->title() }}</td>
              <td>{{ $document->updated_at ? \Illuminate\Support\Carbon::parse($document->updated_at)->format('d M Y') : '—' }}</td>
              <td><a class="tg-btn tg-btn-sm" href="{{ route('tagore.students.documents.download', [$document->owner_id, $document->id]) }}">Download</a></td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
</div></div>
@endsection
