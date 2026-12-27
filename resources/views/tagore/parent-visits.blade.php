@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261225-parent-visits1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>{{ $isParent ? 'Family portal · campus visits' : 'Campus visit approvals' }}</span></div></div><div class="tg-actions">@if($isParent)<a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a>@else<a class="tg-btn" href="{{ route('tagore.dashboard') }}">Workspace</a>@endif<a class="tg-btn" href="{{ route('tagore.parent.visits') }}">Refresh</a></div></header>
  @if(session('success'))<div class="tg-card" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tg-card" role="alert" style="border-color:#e5a6a6;color:#9b1c1c"><strong>Check the visit request details:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  @if($isParent)
  <section class="tg-hero"><div><span class="tg-eyebrow">Family services</span><h1>Plan a campus visit</h1><p>Request an appointment with the school office for a campus tour, meeting, admission enquiry or records visit. The school will confirm your requested time.</p></div></section>
  <section class="tg-card" style="margin-bottom:18px">
    <div class="tg-section-head"><div><h2>New visit request</h2><p>Requests can be cancelled while they are awaiting school confirmation.</p></div></div>
    @if($children->isEmpty() || $institutions->isEmpty())
      <div class="tg-empty"><strong>No linked child or institution</strong><span>Ask the school office to link your parent account before requesting a visit.</span></div>
    @else
    <form method="POST" action="{{ route('tagore.parent.visits.store') }}" class="tg-grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));align-items:end">
      @csrf
      <label>Child<select name="student_id" required><option value="">Choose child</option>@foreach($children as $child)<option value="{{ $child->id }}" @selected(old('student_id')==$child->id)>{{ $child->name }}</option>@endforeach</select></label>
      <label>School / institution<select name="institution_id" required><option value="">Choose institution</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected(old('institution_id')==$institution->id)>{{ $institution->display_name }}</option>@endforeach</select></label>
      <label>Preferred date &amp; time<input type="datetime-local" name="requested_for" min="{{ now()->addMinute()->format('Y-m-d\\TH:i') }}" max="{{ now()->addDays(90)->format('Y-m-d\\TH:i') }}" value="{{ old('requested_for') }}" required></label>
      <label>Visitors<input type="number" name="visitor_count" min="1" max="6" value="{{ old('visitor_count',1) }}" required></label>
      <label>Purpose<select name="purpose" required><option value="campus_tour">Campus tour</option><option value="meeting">Meeting</option><option value="admission">Admission enquiry</option><option value="records">Student records</option><option value="other">Other</option></select></label>
      <label style="grid-column:1/-1">Additional details<textarea name="notes" rows="2" maxlength="1200" placeholder="Share the reason for your visit or who you need to meet.">{{ old('notes') }}</textarea></label>
      <div><button class="tg-btn primary" type="submit">Submit visit request</button></div>
    </form>
    @endif
  </section>
  @else
  <section class="tg-hero"><div><span class="tg-eyebrow">Front office</span><h1>Campus visit approvals</h1><p>Review parent visit requests for your assigned institutions and record a decision.</p></div></section>
  @endif
  <section class="tg-card">
    <div class="tg-section-head"><div><h2>{{ $isParent ? 'Your visit requests' : 'Visit request queue' }}</h2><p>{{ $visits->count() }} request(s) shown · newest preferred dates first</p></div></div>
    @if($visits->isEmpty())<div class="tg-empty"><strong>No visit requests yet</strong><span>New campus visit requests will appear here.</span></div>
    @else
    <div class="tg-table-wrap"><table class="tg-table"><thead><tr>@unless($isParent)<th>Parent</th>@endunless<th>Child</th><th>Institution</th><th>Preferred time</th><th>Purpose</th><th>Visitors</th><th>Status</th><th>Notes / action</th></tr></thead><tbody>
    @foreach($visits as $visit)
      <tr>
        @unless($isParent)<td>{{ $visit->parent_name }}</td>@endunless
        <td>{{ $visit->student_name }}</td><td>{{ $visit->institution }}</td><td>{{ \Carbon\Carbon::parse($visit->requested_for)->format('d M Y, h:i A') }}</td>
        <td>{{ ucfirst(str_replace('_',' ',$visit->purpose)) }}</td><td>{{ $visit->visitor_count }}</td>
        <td><span class="tg-status">{{ ucfirst($visit->status) }}</span>@if($visit->decider_name)<small>By {{ $visit->decider_name }}</small>@endif</td>
        <td>
          @if($visit->notes)<small>{{ $visit->notes }}</small>@endif
          @if($isParent && $visit->status==='pending')
            <form method="POST" action="{{ route('tagore.parent.visits.cancel',$visit->id) }}" onsubmit="return confirm('Cancel this campus visit request?')">@csrf @method('PATCH')<button class="tg-btn" type="submit">Cancel request</button></form>
          @elseif($isManager && $visit->status==='pending')
            <form method="POST" action="{{ route('tagore.parent.visits.decision',$visit->id) }}" style="display:flex;gap:6px;flex-wrap:wrap">@csrf @method('PATCH')<input type="hidden" name="decision" value="approved"><input name="decision_notes" placeholder="Optional note" aria-label="Approval note"><button class="tg-btn primary" type="submit">Approve</button></form>
            <form method="POST" action="{{ route('tagore.parent.visits.decision',$visit->id) }}" style="display:flex;gap:6px;flex-wrap:wrap">@csrf @method('PATCH')<input type="hidden" name="decision" value="rejected"><input name="decision_notes" placeholder="Reason (optional)" aria-label="Rejection note"><button class="tg-btn" type="submit">Decline</button></form>
          @elseif($visit->decision_notes)<small>{{ $visit->decision_notes }}</small>@endif
        </td>
      </tr>
    @endforeach
    </tbody></table></div>
    @endif
  </section>
</div></div>
@endsection
