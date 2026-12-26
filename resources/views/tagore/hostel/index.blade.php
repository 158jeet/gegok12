@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<style>
.tg-hostel-tools{display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:16px}
.tg-hostel-tools label{display:flex;flex-direction:column;gap:5px;min-width:220px;color:var(--tg-muted);font-size:12px;font-weight:700}
.tg-hostel-tools select{min-width:220px}
.tg-hostel-stat{display:flex;flex-direction:column;gap:5px}
.tg-hostel-stat strong{font-size:26px;line-height:1.1;color:var(--tg-text)}
.tg-hostel-stat span{font-size:12px;color:var(--tg-muted)}
.tg-hostel-form{padding:18px}
.tg-hostel-form .tg-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.tg-hostel-form input,.tg-hostel-form select,.tg-hostel-form textarea{width:100%;min-width:0}
.tg-hostel-form textarea{min-height:72px}
.tg-hostel-table{width:100%;border-collapse:collapse;font-size:12px}
.tg-hostel-table-wrap{width:100%;max-width:100%;min-width:0;overflow-x:auto;-webkit-overflow-scrolling:touch}
.tg-section.tg-two>*{min-width:0}
.tg-hostel-table th,.tg-hostel-table td{padding:10px;border-bottom:1px solid var(--tg-line);text-align:left;vertical-align:top}
.tg-hostel-table th{color:var(--tg-muted);font-size:10px;text-transform:uppercase;letter-spacing:.05em}
.tg-hostel-inline{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.tg-hostel-inline select,.tg-hostel-inline input{min-width:110px;width:auto}
.tg-hostel-empty{padding:18px;color:var(--tg-muted);font-size:13px}
@media(max-width:760px){.tg-hostel-form .tg-grid{grid-template-columns:1fr}.tg-hostel-tools,.tg-hostel-tools label,.tg-hostel-tools select{width:100%}.tg-hostel-table{min-width:680px}.tg-hostel-table-wrap{overflow:auto}}
</style>
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar">
    <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none">
      <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group">
      <div><strong>Tagore ERP</strong><span>Hostel & Boarding Operations</span></div>
    </a>
    <div class="tg-top-actions"><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></div>
  </header>

  @if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif

  <section class="tg-hero">
    <div><span class="tg-eyebrow">Campus services · role-scoped</span><h1>Hostel & boarding command centre</h1><p>Resident allocation, roll call, outpass approvals, mess, laundry, incidents and room maintenance in one institution workspace.</p></div>
  </section>

  <div class="tg-hostel-tools">
    <form method="GET" action="{{ route('tagore.hostel.index') }}" class="tg-hostel-tools">
      <label>Institution
        <select name="institution_id" onchange="this.form.submit()">
          @foreach($institutions as $institution)
            <option value="{{ $institution->id }}" @selected((int)$institution->id === (int)$institutionId)>{{ $institution->display_name }}</option>
          @endforeach
        </select>
      </label>
      <noscript><button class="tg-btn">Open institution</button></noscript>
    </form>
  </div>

  <section class="tg-grid" aria-label="Hostel summary">
    <div class="tg-card tg-kpi"><div class="tg-hostel-stat"><strong>{{ number_format($stats['rooms']) }}</strong><span>Rooms registered</span></div></div>
    <div class="tg-card tg-kpi"><div class="tg-hostel-stat"><strong>{{ number_format($stats['occupied']) }} / {{ number_format($stats['beds']) }}</strong><span>Occupied beds</span></div></div>
    <div class="tg-card tg-kpi"><div class="tg-hostel-stat"><strong>{{ number_format($stats['pending_outpasses']) }}</strong><span>Outpasses awaiting decision</span></div></div>
    <div class="tg-card tg-kpi"><div class="tg-hostel-stat"><strong>{{ number_format($stats['open_incidents'] + $stats['open_maintenance']) }}</strong><span>Open incidents & maintenance</span></div></div>
    <div class="tg-card tg-kpi"><div class="tg-hostel-stat"><strong>{{ number_format($stats['open_welfare_followups']) }}</strong><span>Resident wellbeing follow-ups</span></div></div>
  </section>

  <section class="tg-section">
    <div class="tg-section-head"><div><h2>Rooms & resident allocation</h2><p>Room capacity is enforced; a student can have only one active hostel bed in an institution.</p></div></div>
    <div class="tg-two">
      @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty())
      <div class="tg-card tg-hostel-form">
        <h3>Create room</h3>
        <form method="POST" action="{{ route('tagore.hostel.rooms.store') }}" class="tg-form">
          @csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
          <div class="tg-grid">
            <label class="tg-field"><span>Hostel / block</span><input name="hostel_name" required maxlength="100"></label>
            <label class="tg-field"><span>Room number</span><input name="room_no" required maxlength="30"></label>
            <label class="tg-field"><span>Bed capacity</span><input type="number" name="beds" min="1" max="100" value="1" required></label>
            <label class="tg-field"><span>Monthly hostel fee (₹)</span><input type="number" name="fee" min="0" step="0.01" value="0"></label>
          </div>
          <button class="tg-btn primary">Add room</button>
        </form>
      </div>
      <div class="tg-card tg-hostel-form">
        <h3>Allocate a resident</h3>
        <form method="POST" action="{{ route('tagore.hostel.allocations.store') }}" class="tg-form">
          @csrf
          <div class="tg-grid">
            <label class="tg-field"><span>Room</span><select name="room_id" required>@foreach($rooms as $room)<option value="{{ $room->id }}">{{ $room->hostel_name }} / {{ $room->room_no }} · {{ $room->occupied_beds }}/{{ $room->beds }} occupied</option>@endforeach</select></label>
            <label class="tg-field"><span>Student</span><select name="student_id" required>@foreach($students as $student)<option value="{{ $student->id }}">{{ $student->name }} · #{{ $student->id }}</option>@endforeach</select></label>
            <label class="tg-field"><span>Bed identifier</span><input name="bed_no" required placeholder="e.g. 1 or B-01"></label>
            <label class="tg-field"><span>Check-in date</span><input type="date" name="check_in" value="{{ today()->toDateString() }}" required></label>
          </div>
          <button class="tg-btn primary">Allocate bed</button>
        </form>
      </div>
      @endif
    </div>
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px;margin-top:14px">
      <table class="tg-hostel-table"><thead><tr><th>Hostel</th><th>Room</th><th>Capacity</th><th>Occupancy</th><th>Monthly fee</th><th>Status</th></tr></thead><tbody>
      @forelse($rooms as $room)
        <tr><td>{{ $room->hostel_name }}</td><td>{{ $room->room_no }}</td><td>{{ $room->beds }}</td><td>{{ $room->occupied_beds }} / {{ $room->beds }}</td><td>₹{{ number_format((float)$room->fee,2) }}</td><td><span class="tg-status {{ $room->occupied_beds >= $room->beds ? 'warning' : 'success' }}">{{ $room->occupied_beds >= $room->beds ? 'Full' : 'Available' }}</span></td></tr>
      @empty
        <tr><td colspan="6" class="tg-hostel-empty">No rooms registered for this institution yet.</td></tr>
      @endforelse
      </tbody></table>
    </div>
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px;margin-top:14px">
      <h3>Current residents</h3>
      <table class="tg-hostel-table"><thead><tr><th>Resident</th><th>Hostel / room</th><th>Bed</th><th>Check-in</th><th>Action</th></tr></thead><tbody>
      @forelse($allocations as $allocation)
        <tr><td>{{ $allocation->student_name }} <span class="tg-list-meta">#{{ $allocation->student_id }}</span></td><td>{{ $allocation->hostel_name }} / {{ $allocation->room_no }}</td><td>{{ $allocation->bed_no }}</td><td>{{ $allocation->check_in }}</td><td>
          @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty())
          <form method="POST" action="{{ route('tagore.hostel.allocations.checkout',$allocation->id) }}" class="tg-hostel-inline">@csrf<input type="date" name="check_out" value="{{ today()->toDateString() }}"><button class="tg-btn">Check out</button></form>
          @else<span class="tg-list-meta">Active</span>@endif
        </td></tr>
      @empty
        <tr><td colspan="5" class="tg-hostel-empty">No active residents. Add room capacity and allocate students to begin.</td></tr>
      @endforelse
      </tbody></table>
    </div>
  </section>

  <section class="tg-section tg-two">
    @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty())
    <div class="tg-card tg-hostel-form">
      <h3>Daily hostel roll call</h3><p class="tg-list-meta">Morning, evening and night checks. Re-saving a session updates the same record instead of duplicating attendance.</p>
      <form method="POST" action="{{ route('tagore.hostel.roll-call.store') }}" class="tg-form">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="tg-grid">
          <label class="tg-field"><span>Resident</span><select name="student_id" required>@foreach($allocations as $a)<option value="{{ $a->student_id }}">{{ $a->student_name }} · {{ $a->hostel_name }}/{{ $a->room_no }}</option>@endforeach</select></label>
          <label class="tg-field"><span>Date</span><input type="date" name="attendance_date" value="{{ today()->toDateString() }}" required></label>
          <label class="tg-field"><span>Session</span><select name="session"><option value="morning">Morning</option><option value="evening">Evening</option><option value="night">Night</option></select></label>
          <label class="tg-field"><span>Status</span><select name="status"><option value="present">Present</option><option value="absent">Absent</option><option value="late">Late</option><option value="on_leave">On approved leave</option></select></label>
          <label class="tg-field"><span>Remarks</span><input name="remarks" maxlength="500"></label>
        </div><button class="tg-btn primary">Save roll call</button>
      </form>
    </div>
    <div class="tg-card tg-hostel-form">
      <h3>Outpass request</h3><p class="tg-list-meta">Outpasses require a separate approval decision; the requester cannot approve their own request.</p>
      <form method="POST" action="{{ route('tagore.hostel.outpasses.store') }}" class="tg-form">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="tg-grid">
          <label class="tg-field"><span>Resident</span><select name="student_id" required>@foreach($allocations as $a)<option value="{{ $a->student_id }}">{{ $a->student_name }} · #{{ $a->student_id }}</option>@endforeach</select></label>
          <label class="tg-field"><span>Purpose</span><input name="purpose" required maxlength="120" placeholder="Home visit, medical, etc."></label>
          <label class="tg-field"><span>Departure</span><input type="datetime-local" name="departure_at" required></label>
          <label class="tg-field"><span>Expected return</span><input type="datetime-local" name="expected_return_at" required></label>
          <label class="tg-field"><span>Reason</span><textarea name="reason" required maxlength="2000"></textarea></label>
        </div><button class="tg-btn primary">Submit for approval</button>
      </form>
    </div>
    @endif
  </section>

  <section class="tg-section">
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px">
      <div class="tg-section-head"><div><h3>Outpass approvals</h3><p>Pending requests are prioritised above decided requests.</p></div></div>
      <table class="tg-hostel-table"><thead><tr><th>Resident</th><th>Purpose / reason</th><th>Departure</th><th>Expected return</th><th>Status / decision</th></tr></thead><tbody>
      @forelse($outpasses as $pass)
        <tr><td>{{ $pass->student_name }}</td><td>{{ $pass->purpose }}<div class="tg-list-meta">{{ $pass->reason }}</div></td><td>{{ $pass->departure_at }}</td><td>{{ $pass->expected_return_at }}</td><td>
          <span class="tg-status {{ $pass->status === 'approved' ? 'success' : ($pass->status === 'rejected' ? 'danger' : 'warning') }}">{{ ucfirst($pass->status) }}</span>
          @if($pass->status === 'pending' && ($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty()))
          <form method="POST" action="{{ route('tagore.hostel.outpasses.decision',$pass->id) }}" class="tg-hostel-inline" style="margin-top:8px">@csrf @method('PATCH')<input name="decision_notes" placeholder="Decision note"><button class="tg-btn primary" name="decision" value="approved">Approve</button><button class="tg-btn" name="decision" value="rejected">Reject</button></form>
          @endif
        </td></tr>
      @empty<tr><td colspan="5" class="tg-hostel-empty">No outpass requests recorded.</td></tr>@endforelse
      </tbody></table>
    </div>
  </section>

  <section class="tg-section tg-two">
    @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','MESS_INCHARGE'])->isNotEmpty())
    <div class="tg-card tg-hostel-form">
      <h3>Publish mess menu</h3>
      <form method="POST" action="{{ route('tagore.hostel.mess.menu') }}" class="tg-form">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="tg-grid"><label class="tg-field"><span>Date</span><input type="date" name="menu_date" value="{{ today()->toDateString() }}" required></label><label class="tg-field"><span>Meal</span><select name="meal_slot"><option value="breakfast">Breakfast</option><option value="lunch">Lunch</option><option value="evening_snacks">Evening snacks</option><option value="dinner">Dinner</option></select></label><label class="tg-field"><span>Menu</span><textarea name="menu" required maxlength="5000" placeholder="Enter menu items and notes"></textarea></label></div>
        <button class="tg-btn primary">Publish menu</button>
      </form>
    </div>
    @endif
    @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','MESS_INCHARGE','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty())
    <div class="tg-card tg-hostel-form">
      <h3>Record meal attendance</h3>
      <form method="POST" action="{{ route('tagore.hostel.mess.attendance') }}" class="tg-form">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="tg-grid"><label class="tg-field"><span>Resident</span><select name="student_id" required>@foreach($allocations as $a)<option value="{{ $a->student_id }}">{{ $a->student_name }}</option>@endforeach</select></label><label class="tg-field"><span>Date</span><input type="date" name="meal_date" value="{{ today()->toDateString() }}" required></label><label class="tg-field"><span>Meal</span><select name="meal_slot"><option value="breakfast">Breakfast</option><option value="lunch">Lunch</option><option value="evening_snacks">Evening snacks</option><option value="dinner">Dinner</option></select></label><label class="tg-field"><span>Attendance</span><select name="status"><option value="taken">Taken</option><option value="skipped">Skipped</option></select></label></div>
        <button class="tg-btn primary">Save meal attendance</button>
      </form>
    </div>
    @endif
  </section>

  <section class="tg-section tg-two">
    @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty())
    <div class="tg-card tg-hostel-form">
      <h3>Laundry ticket</h3>
      <form method="POST" action="{{ route('tagore.hostel.laundry.store') }}" class="tg-form">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="tg-grid"><label class="tg-field"><span>Resident</span><select name="student_id" required>@foreach($allocations as $a)<option value="{{ $a->student_id }}">{{ $a->student_name }}</option>@endforeach</select></label><label class="tg-field"><span>Items count</span><input type="number" name="item_count" min="1" max="500" value="1"></label><label class="tg-field"><span>Items summary</span><input name="items_summary" required maxlength="500" placeholder="Uniform, bedsheet, etc."></label></div>
        <button class="tg-btn primary">Create laundry ticket</button>
      </form>
    </div>
    <div class="tg-card tg-hostel-form">
      <h3>Report hostel incident</h3>
      <form method="POST" action="{{ route('tagore.hostel.incidents.store') }}" class="tg-form">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="tg-grid"><label class="tg-field"><span>Resident (optional)</span><select name="student_id"><option value="">General incident</option>@foreach($allocations as $a)<option value="{{ $a->student_id }}">{{ $a->student_name }}</option>@endforeach</select></label><label class="tg-field"><span>Incident time</span><input type="datetime-local" name="incident_at" required></label><label class="tg-field"><span>Category</span><input name="category" required maxlength="80" placeholder="Safety, health, discipline..."></label><label class="tg-field"><span>Severity</span><select name="severity"><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option><option value="critical">Critical</option></select></label><label class="tg-field"><span>Description</span><textarea name="description" required maxlength="5000"></textarea></label></div>
        <button class="tg-btn primary">Record incident</button>
      </form>
    </div>
    @endif
  </section>

  @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty())
  <section class="tg-section tg-two">
    <div class="tg-card tg-hostel-form">
      <h3>Resident wellbeing check-in</h3>
      <p class="tg-list-meta">Record a brief morale check-in. Low or distressed ratings automatically create a follow-up for the hostel team.</p>
      <form method="POST" action="{{ route('tagore.hostel.welfare.store') }}" class="tg-form">@csrf
        <input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="tg-grid">
          <label class="tg-field"><span>Resident</span><select name="student_id" required>@foreach($allocations as $a)<option value="{{ $a->student_id }}">{{ $a->student_name }} · {{ $a->hostel_name }}/{{ $a->room_no }}</option>@endforeach</select></label>
          <label class="tg-field"><span>Check-in date</span><input type="date" name="checkin_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
          <label class="tg-field"><span>How is the resident feeling?</span><select name="mood" required><option value="positive">Positive</option><option value="stable" selected>Stable</option><option value="low">Low</option><option value="distressed">Distressed</option></select></label>
          <label class="tg-field"><span>Wellbeing score (1–5)</span><input type="number" name="score" min="1" max="5" value="3" required></label>
          <label class="tg-field"><span>Notes / support requested</span><textarea name="notes" maxlength="2000" placeholder="Brief, factual notes for the authorised hostel team"></textarea></label>
          <label class="tg-field"><span>Follow-up</span><select name="follow_up_required"><option value="0">Not required</option><option value="1">Please follow up</option></select></label>
        </div>
        <button class="tg-btn primary">Save wellbeing check-in</button>
      </form>
    </div>
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px">
      <h3>Resident wellbeing & follow-up register</h3>
      <table class="tg-hostel-table"><thead><tr><th>Date / resident</th><th>Mood</th><th>Score</th><th>Notes</th><th>Follow-up</th><th>Action</th></tr></thead><tbody>
      @forelse($welfareCheckins as $checkin)
        <tr>
          <td>{{ $checkin->checkin_date }}<div class="tg-list-meta">{{ $checkin->student_name }}</div></td>
          <td><span class="tg-status {{ $checkin->mood === 'positive' ? 'success' : (in_array($checkin->mood, ['low','distressed'], true) ? 'danger' : 'warning') }}">{{ ucfirst($checkin->mood) }}</span></td>
          <td>{{ $checkin->score }} / 5</td>
          <td>{{ $checkin->notes ?: '—' }}</td>
          <td>{{ ucfirst(str_replace('_', ' ', $checkin->follow_up_status)) }}@if($checkin->follow_up_note)<div class="tg-list-meta">{{ $checkin->follow_up_note }}</div>@endif</td>
          <td>
            @if($checkin->follow_up_required && $checkin->follow_up_status !== 'resolved')
              <form method="POST" action="{{ route('tagore.hostel.welfare.update', $checkin->id) }}" class="tg-form">@csrf @method('PATCH')
                <select name="follow_up_status"><option value="open" @selected($checkin->follow_up_status === 'open')>Open</option><option value="in_progress" @selected($checkin->follow_up_status === 'in_progress')>In progress</option><option value="resolved">Resolved</option></select>
                <input name="follow_up_note" maxlength="2000" placeholder="Action / follow-up note" value="{{ $checkin->follow_up_note }}">
                <button class="tg-btn">Update</button>
              </form>
            @else
              <span class="tg-list-meta">{{ $checkin->reviewer_name ?: $checkin->recorder_name }}</span>
            @endif
          </td>
        </tr>
      @empty<tr><td colspan="6" class="tg-hostel-empty">No wellbeing check-ins recorded for this institution.</td></tr>@endforelse
      </tbody></table>
    </div>
  </section>
  @endif

  <section class="tg-section">
    @if($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','HOSTEL','HOSTEL_SUPERINTENDENT','WARDEN'])->isNotEmpty())
    <div class="tg-card tg-hostel-form">
      <h3>Room maintenance request</h3>
      <form method="POST" action="{{ route('tagore.hostel.maintenance.store') }}" class="tg-form">@csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}">
        <div class="tg-grid"><label class="tg-field"><span>Room (optional)</span><select name="room_id"><option value="">Common area / hostel-wide</option>@foreach($rooms as $r)<option value="{{ $r->id }}">{{ $r->hostel_name }} / {{ $r->room_no }}</option>@endforeach</select></label><label class="tg-field"><span>Category</span><input name="category" required maxlength="80" placeholder="Electrical, plumbing, furniture..."></label><label class="tg-field"><span>Priority</span><select name="priority"><option value="normal">Normal</option><option value="low">Low</option><option value="high">High</option><option value="urgent">Urgent</option></select></label><label class="tg-field"><span>Due date</span><input type="date" name="due_date"></label><label class="tg-field"><span>Description</span><textarea name="description" required maxlength="5000"></textarea></label></div>
        <button class="tg-btn primary">Create maintenance request</button>
      </form>
    </div>
    @endif
  </section>

  <section class="tg-section tg-two">
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px">
      <h3>Today's roll call</h3><table class="tg-hostel-table"><thead><tr><th>Resident</th><th>Session</th><th>Status</th><th>Remarks</th></tr></thead><tbody>
      @forelse($rollCalls as $call)<tr><td>{{ $call->student_name }}</td><td>{{ ucfirst($call->session) }}</td><td><span class="tg-status {{ $call->status === 'present' ? 'success' : 'warning' }}">{{ ucfirst(str_replace('_',' ',$call->status)) }}</span></td><td>{{ $call->remarks }}</td></tr>
      @empty<tr><td colspan="4" class="tg-hostel-empty">No roll call entries for today.</td></tr>@endforelse
      </tbody></table>
    </div>
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px">
      <h3>Mess menu</h3><table class="tg-hostel-table"><thead><tr><th>Date</th><th>Meal</th><th>Menu</th></tr></thead><tbody>
      @forelse($menus as $menu)<tr><td>{{ $menu->menu_date }}</td><td>{{ ucfirst(str_replace('_',' ',$menu->meal_slot)) }}</td><td>{{ $menu->menu }}</td></tr>
      @empty<tr><td colspan="3" class="tg-hostel-empty">No menus published for the selected dates.</td></tr>@endforelse
      </tbody></table>
    </div>
  </section>

  <section class="tg-section tg-two">
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px">
      <h3>Laundry register</h3><table class="tg-hostel-table"><thead><tr><th>Ticket</th><th>Resident</th><th>Items</th><th>Status</th><th>Update</th></tr></thead><tbody>
      @forelse($laundry as $ticket)<tr><td>{{ $ticket->ticket_no }}</td><td>{{ $ticket->student_name }}</td><td>{{ $ticket->items_summary }} · {{ $ticket->item_count }}</td><td>{{ ucfirst($ticket->status) }}</td><td><form method="POST" action="{{ route('tagore.hostel.laundry.update',$ticket->id) }}" class="tg-hostel-inline">@csrf @method('PATCH')<select name="status"><option value="collected" @selected($ticket->status==='collected')>Collected</option><option value="washing" @selected($ticket->status==='washing')>Washing</option><option value="ready" @selected($ticket->status==='ready')>Ready</option><option value="returned" @selected($ticket->status==='returned')>Returned</option><option value="lost" @selected($ticket->status==='lost')>Lost</option></select><button class="tg-btn">Save</button></form></td></tr>
      @empty<tr><td colspan="5" class="tg-hostel-empty">No laundry tickets recorded.</td></tr>@endforelse
      </tbody></table>
    </div>
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px">
      <h3>Incidents register</h3><table class="tg-hostel-table"><thead><tr><th>When</th><th>Resident</th><th>Severity</th><th>Incident</th><th>Resolution</th></tr></thead><tbody>
      @forelse($incidents as $incident)<tr><td>{{ $incident->incident_at }}</td><td>{{ $incident->student_name ?: 'General' }}</td><td><span class="tg-status {{ in_array($incident->severity,['high','critical'],true) ? 'danger' : 'warning' }}">{{ ucfirst($incident->severity) }}</span></td><td>{{ $incident->category }}<div class="tg-list-meta">{{ $incident->description }}</div></td><td><form method="POST" action="{{ route('tagore.hostel.incidents.update',$incident->id) }}" class="tg-form">@csrf @method('PATCH')<select name="status"><option value="open" @selected($incident->status==='open')>Open</option><option value="investigating" @selected($incident->status==='investigating')>Investigating</option><option value="resolved" @selected($incident->status==='resolved')>Resolved</option><option value="closed" @selected($incident->status==='closed')>Closed</option></select><input name="action_taken" placeholder="Action taken" value="{{ $incident->action_taken }}"><button class="tg-btn">Update</button></form></td></tr>
      @empty<tr><td colspan="5" class="tg-hostel-empty">No incidents recorded.</td></tr>@endforelse
      </tbody></table>
    </div>
  </section>

  <section class="tg-section">
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px">
      <h3>Maintenance register</h3><table class="tg-hostel-table"><thead><tr><th>Room</th><th>Category / details</th><th>Priority</th><th>Due</th><th>Workflow</th></tr></thead><tbody>
      @forelse($maintenance as $item)<tr><td>{{ $item->hostel_name ? $item->hostel_name.' / '.$item->room_no : 'Common area' }}</td><td>{{ $item->category }}<div class="tg-list-meta">{{ $item->description }}</div></td><td><span class="tg-status {{ in_array($item->priority,['high','urgent'],true) ? 'danger' : 'warning' }}">{{ ucfirst($item->priority) }}</span></td><td>{{ $item->due_date ?: '—' }}</td><td><form method="POST" action="{{ route('tagore.hostel.maintenance.update',$item->id) }}" class="tg-hostel-inline">@csrf @method('PATCH')<select name="status"><option value="open" @selected($item->status==='open')>Open</option><option value="in_progress" @selected($item->status==='in_progress')>In progress</option><option value="blocked" @selected($item->status==='blocked')>Blocked</option><option value="completed" @selected($item->status==='completed')>Completed</option><option value="cancelled" @selected($item->status==='cancelled')>Cancelled</option></select><button class="tg-btn">Update</button></form></td></tr>
      @empty<tr><td colspan="5" class="tg-hostel-empty">No maintenance requests recorded.</td></tr>@endforelse
      </tbody></table>
    </div>
  </section>

  <section class="tg-section">
    <div class="tg-card tg-hostel-table-wrap" style="padding:16px">
      <div class="tg-section-head"><div><h3>Hostel activity audit</h3><p>Append-only record of who performed each resident, mess, laundry, safety and maintenance action.</p></div></div>
      <table class="tg-hostel-table"><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Record</th><th>Reference</th></tr></thead><tbody>
      @forelse($events as $event)
        <tr><td>{{ $event->occurred_at }}</td><td>{{ $event->actor_name }}</td><td>{{ ucwords(strtolower(str_replace('_',' ',$event->event_type))) }}</td><td>{{ ucwords(str_replace('_',' ',$event->subject_type)) }}</td><td>#{{ $event->subject_id }}</td></tr>
      @empty
        <tr><td colspan="5" class="tg-hostel-empty">No activity recorded yet. New actions will appear here with actor and timestamp.</td></tr>
      @endforelse
      </tbody></table>
    </div>
  </section>
</div></div>
@endsection
