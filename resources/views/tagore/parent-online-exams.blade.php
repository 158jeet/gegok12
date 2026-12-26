@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261226-parent-online-exams1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>Family learning</span></div></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a><a class="tg-btn primary" href="{{ route('tagore.parent.online-exams') }}">Refresh</a></div></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">Family workspace</span><h1>Online exam progress</h1><p>Review online examination attempts and published scores for your linked children. This is a read-only parent view.</p></div></section>
  <section class="tg-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
    <article class="tg-card"><span class="tg-muted">Linked children</span><h2>{{ $children->count() }}</h2></article>
    <article class="tg-card"><span class="tg-muted">Exam attempts</span><h2>{{ $attempts->count() }}</h2></article>
    <article class="tg-card"><span class="tg-muted">Submitted</span><h2>{{ $attempts->where('status','submitted')->count() }}</h2></article>
  </section>
  <section class="tg-card">
    <div class="tg-section-head"><div><h2>Children's online exams</h2><p>Only attempts belonging to your active linked children are shown. Question content, answer keys and candidate sessions are never exposed here.</p></div></div>
    @if($attempts->isEmpty())
      <div class="tg-empty"><strong>No online exam attempts yet</strong><span>When your child starts an online exam, its progress and any submitted score will appear here.</span></div>
    @else
      <div style="overflow-x:auto">
        <table class="tg-table" style="width:100%;min-width:760px">
          <thead><tr><th>Exam</th><th>Child</th><th>School</th><th>Attempt</th><th>Status</th><th>Score</th><th>Accuracy</th><th>Submitted</th></tr></thead>
          <tbody>
          @foreach($attempts as $attempt)
            <tr>
              <td><strong>{{ $attempt->exam_title }}</strong><div class="tg-muted">{{ str($attempt->exam_track ?: 'Online exam')->replace('_',' ')->upper() }}</div></td>
              <td>{{ $attempt->student_name }}</td><td>{{ $attempt->institution }}</td><td>{{ $attempt->attempt_no }}</td>
              <td><span class="tg-status">{{ str($attempt->status)->replace('_',' ')->title() }}</span></td>
              <td>{{ $attempt->status === 'submitted' ? number_format((float) $attempt->score,2).' / '.number_format((float) $attempt->max_score,2) : '—' }}</td>
              <td>{{ $attempt->status === 'submitted' ? number_format((float) $attempt->accuracy,1).'%' : '—' }}</td>
              <td>{{ $attempt->submitted_at ? \Illuminate\Support\Carbon::parse($attempt->submitted_at)->format('d M Y, h:i A') : '—' }}</td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
</div></div>
@endsection
