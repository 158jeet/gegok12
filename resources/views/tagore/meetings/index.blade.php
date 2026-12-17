@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Parent–Teacher Meetings</span></div></div><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Academic engagement</span><h1>Parent–teacher meetings</h1><p>Schedule teacher conferences, publish bookable time slots, and keep a traceable record of parent attendance.</p></div></section>
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
<section class="tg-card"><div class="tg-section-head"><div><h2>Schedule a meeting</h2><p>Only active institution classes and teachers can be selected. Parents see meetings for their linked child’s class.</p></div></div>
<form class="tg-form" method="POST" action="{{ route('tagore.meetings.store') }}">@csrf
<div class="tg-grid">
<label class="tg-field"><span>Institution</span><select name="institution_id" id="ptm-institution" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Academic class / section</span><select name="standard_link_id" required>@foreach($classes as $class)<option value="{{ $class->id }}" data-institution="{{ $class->institution_id }}" data-year="{{ $class->academic_year_id }}">Class {{ $class->standard_id }} / Section {{ $class->section_id }}</option>@endforeach</select></label>
<label class="tg-field"><span>Academic year</span><select name="academic_year_id" required>@foreach($classes->unique('academic_year_id') as $class)<option value="{{ $class->academic_year_id }}" data-institution="{{ $class->institution_id }}">{{ $class->academic_year_id }}</option>@endforeach</select></label>
<label class="tg-field"><span>Teacher</span><select name="teacher_id" required>@foreach($teachers as $teacher)<option value="{{ $teacher->id }}" data-institution="{{ $teacher->institution_id }}">{{ $teacher->name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Meeting title</span><input name="title" required maxlength="190" placeholder="Term progress discussion"></label>
<label class="tg-field"><span>Location / mode</span><input name="location" maxlength="190" placeholder="School campus / Room 4"></label>
<label class="tg-field"><span>Starts</span><input type="datetime-local" name="starts_at" required></label>
<label class="tg-field"><span>Ends</span><input type="datetime-local" name="ends_at" required></label>
<label class="tg-field"><span>Slot duration (minutes)</span><select name="slot_minutes"><option>5</option><option selected>10</option><option>15</option><option>20</option><option>30</option><option>60</option></select></label>
<label class="tg-field" style="grid-column:1/-1"><span>Agenda / preparation notes</span><textarea name="agenda" rows="3" maxlength="4000"></textarea></label>
</div><button class="tg-btn primary" type="submit">Publish meeting slots</button></form></section>
@endif
<section class="tg-card"><div class="tg-section-head"><div><h2>Upcoming meetings</h2><p>{{ $meetings->count() }} meeting(s) available in your authorized institution/class scope.</p></div></div>
@if($meetings->isEmpty())<p class="muted">No upcoming parent–teacher meetings are published yet.</p>@endif
@foreach($meetings as $meeting)
<article class="tg-card" style="margin:14px 0">
<div class="tg-section-head"><div><span class="tg-eyebrow">{{ $meeting->institution_name }}</span><h3>{{ $meeting->title }}</h3><p>{{ $meeting->teacher_name }} · {{ \Carbon\Carbon::parse($meeting->starts_at)->format('d M Y, h:i A') }} – {{ \Carbon\Carbon::parse($meeting->ends_at)->format('h:i A') }} · {{ $meeting->location ?: 'Location to be confirmed' }}</p></div><span class="tg-status">{{ ucfirst($meeting->status) }}</span></div>
@if($meeting->agenda)<p>{{ $meeting->agenda }}</p>@endif
@if($roles->contains('PARENT'))
<div class="tg-grid">@foreach($slots->get($meeting->id, collect()) as $slot)
<div class="tg-module"><b>{{ \Carbon\Carbon::parse($slot->starts_at)->format('h:i A') }} – {{ \Carbon\Carbon::parse($slot->ends_at)->format('h:i A') }}</b>
@if((int) $slot->booked_count < (int) $slot->capacity)
<form method="POST" action="{{ route('tagore.meetings.book', $slot->id) }}">@csrf
<label class="tg-field"><span>Child</span><select name="student_id" required>@foreach($children as $child)<option value="{{ $child->id }}">{{ $child->name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Note for teacher (optional)</span><input name="parent_notes" maxlength="1000"></label>
<button class="tg-btn primary" type="submit">Book this slot</button></form>
@else<span class="tg-status warning">Slot full</span>@endif</div>
@endforeach</div>
@if($bookings->get($meeting->id, collect())->isNotEmpty())
<div class="tg-module" style="margin-top:14px"><b>Your meeting bookings</b>
@foreach($bookings->get($meeting->id, collect()) as $booking)
<div class="tg-list-item"><div><b>{{ $booking->student_name }}</b><div class="tg-list-meta">{{ ucfirst($booking->status) }} · {{ $booking->parent_notes ?: 'No note provided' }}</div></div>
@if($booking->status === 'booked')<form method="POST" action="{{ route('tagore.meetings.cancel', $booking->id) }}">@csrf @method('PATCH')<button class="tg-btn" type="submit">Cancel booking</button></form>@endif
</div>
@endforeach
</div>
@endif
@endif
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())
<h4>Parent bookings</h4>@foreach($bookings->get($meeting->id, collect()) as $booking)
<div class="tg-three" style="align-items:center"><div><b>{{ $booking->student_name }}</b><p>{{ $booking->parent_name }} · {{ $booking->parent_notes ?: 'No note provided' }}</p></div><div><span class="tg-status">{{ ucfirst($booking->status) }}</span></div><div>
@if($booking->status === 'booked')<form method="POST" action="{{ route('tagore.meetings.decide', $booking->id) }}">@csrf @method('PATCH')<select name="decision"><option value="completed">Completed</option><option value="no_show">Did not attend</option></select><button class="tg-btn" type="submit">Record outcome</button></form>@endif
</div></div>@endforeach
@endif
</article>
@endforeach
</section></div></div>
<script>
(() => { const i=document.getElementById('ptm-institution'), c=document.querySelector('select[name="standard_link_id"]'), y=document.querySelector('select[name="academic_year_id"]'), t=document.querySelector('select[name="teacher_id"]'); if(!i||!c||!y||!t)return; function f(s,v){let first=null;Array.from(s.options).forEach(o=>{const ok=o.dataset.institution===v;o.hidden=!ok;if(ok&&first===null)first=o;});if(first)s.value=first.value;} function u(){f(c,i.value);f(t,i.value);f(y,i.value);if(c.selectedOptions[0])y.value=c.selectedOptions[0].dataset.year;} i.addEventListener('change',u);c.addEventListener('change',()=>{if(c.selectedOptions[0])y.value=c.selectedOptions[0].dataset.year;});u(); })();
</script>
@endsection