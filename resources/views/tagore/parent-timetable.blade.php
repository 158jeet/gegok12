@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<link rel="stylesheet" href="{{ asset('css/parent-timetable.css') . '?v=20261217-parent-timetable1' }}">
<div class="tg-app parent-timetable"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>Family academics</span></div></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a><a class="tg-btn primary" href="{{ route('tagore.parent.timetable') }}">Refresh</a></div></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">Academics & learning</span><h1>My children's timetable</h1><p>Weekly class periods, subjects, teachers and any approved substitute teacher for today.</p></div></section>
  @if($children->isEmpty())
    <section class="tg-card"><div class="tg-empty"><strong>No linked children found</strong><span>Active child links will appear here.</span></div></section>
  @else
    @php $dayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday']; @endphp
    @foreach($children as $child)
      <section class="tg-card parent-child-timetable">
        <div class="tg-section-head"><div><h2>{{ $child->name }}</h2>
          @if($child->academic)<p>{{ $child->academic->institution }} · Class {{ $child->academic->class_name }} / {{ $child->academic->section_name }} · {{ $child->academic->academic_year }}</p>@else<p>Class assignment not available</p>@endif
        </div><span class="tg-status">{{ $child->days->flatten(1)->count() }} periods scheduled</span></div>
        @if(!$child->academic)
          <div class="tg-empty"><strong>Academic class not linked</strong><span>Contact the school office to confirm the student's active class assignment.</span></div>
        @elseif($child->days->isEmpty())
          <div class="tg-empty"><strong>No timetable published yet</strong><span>The weekly timetable will appear after the school publishes class periods.</span></div>
        @else
          <div class="parent-week-grid">
            @foreach($child->days as $day => $slots)
              <div class="parent-day-card">
                <h3>{{ $dayNames[$day] ?? 'Day' }}</h3>
                <div class="tg-table-wrap"><table class="tg-table">
                  <thead><tr><th>Period / time</th><th>Subject</th><th>Teacher</th><th>Room</th></tr></thead>
                  <tbody>
                  @foreach($slots as $slot)
                    <tr>
                      <td><strong>{{ $slot->period_no }}</strong><small>{{ substr($slot->starts_at,0,5) }}–{{ substr($slot->ends_at,0,5) }}</small></td>
                      <td><strong>{{ $slot->subject_name ?: 'Class period' }}</strong>@if($slot->subject_code)<small>{{ $slot->subject_code }}</small>@endif</td>
                      <td>@if($slot->substitute_teacher_name)<span class="tg-status warning">Substitute today</span><strong>{{ $slot->substitute_teacher_name }}</strong>@else{{ $slot->teacher_name }}@endif</td>
                      <td>{{ $slot->room ?: '—' }}</td>
                    </tr>
                  @endforeach
                  </tbody>
                </table></div>
              </div>
            @endforeach
          </div>
        @endif
      </section>
    @endforeach
  @endif
</div></div>
@endsection
