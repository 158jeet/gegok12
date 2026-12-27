@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261224-parent-study-center1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>Family learning</span></div></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a><a class="tg-btn primary" href="{{ route('tagore.parent.study-center') }}">Refresh</a></div></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">Academics &amp; learning</span><h1>Study center &amp; courses</h1><p>Published learning resources and course enrolments associated with your linked children’s schools.</p></div></section>
  <section class="tg-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
    <article class="tg-card"><span class="tg-muted">Linked children</span><h2>{{ $children->count() }}</h2></article>
    <article class="tg-card"><span class="tg-muted">Available courses</span><h2>{{ $courses->count() }}</h2></article>
    <article class="tg-card"><span class="tg-muted">Published resources</span><h2>{{ $content->count() }}</h2></article>
    <article class="tg-card"><span class="tg-muted">Active enrolments</span><h2>{{ $enrollments->flatten(1)->count() }}</h2></article>
  </section>
  <section class="tg-card">
    <div class="tg-section-head"><div><h2>Courses</h2><p>Courses published by your children’s institutions and their current enrolment status.</p></div></div>
    @forelse($courses as $course)
      @php($courseEnrolments = $enrollments->get($course->id, collect()))
      <article class="tg-card" style="margin:12px 0">
        <div class="tg-section-head"><div><h3>{{ $course->title }}</h3><p>{{ $course->institution }}@if($course->code) · {{ $course->code }}@endif</p></div><strong>{{ $courseEnrolments->isNotEmpty() ? 'Enrolled' : 'Available' }}</strong></div>
        @if($course->description)<p>{{ $course->description }}</p>@endif
        <p class="tg-muted">Grades: {{ $course->grade_range ?: 'All grades' }} · Fee: {{ $course->fee !== null ? '₹'.number_format((float)$course->fee,2) : 'Not specified' }}</p>
        @if($courseEnrolments->isNotEmpty())
          <ul>@foreach($courseEnrolments as $enrolment)<li>{{ $enrolment->student_name }} — {{ number_format((float)$enrolment->progress,1) }}% progress</li>@endforeach</ul>
        @else
          <p class="tg-muted">Contact the school to confirm eligibility and enrolment.</p>
        @endif
      </article>
    @empty
      <div class="tg-empty"><strong>No courses published yet</strong><span>Courses from your linked children’s schools will appear here.</span></div>
    @endforelse
  </section>
  <section class="tg-card">
    <div class="tg-section-head"><div><h2>Published learning resources</h2><p>Study material shared by your children’s schools.</p></div></div>
    @forelse($content as $resource)
      <article class="tg-card" style="margin:12px 0">
        <h3>{{ $resource->title }}</h3>
        <p class="tg-muted">{{ $resource->institution }} · {{ ucfirst(str_replace('_',' ',$resource->content_type)) }}@if($resource->subject) · {{ $resource->subject }}@endif · {{ $resource->grade_range ?: 'All grades' }}</p>
        @if($resource->path)<a class="tg-btn primary" href="{{ \Illuminate\Support\Facades\Storage::url($resource->path) }}" target="_blank" rel="noopener">Open resource</a>@endif
      </article>
    @empty
      <div class="tg-empty"><strong>No learning resources published yet</strong><span>New study materials will appear here after the school publishes them.</span></div>
    @endforelse
  </section>
</div></div>
@endsection
