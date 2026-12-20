<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $student->name }} · Tagore ERP</title><link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}"><link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div><div class="tg-shell">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><img class="tg-logo" src="/uploads/tgi-logo.webp" alt="Tagore Group of Institutions"><div><strong>Tagore ERP</strong><span>Student profile</span></div></a><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.dashboard') }}">← Dashboard</a></div></header>
<main class="tg-main">
<section class="tg-hero"><h1>{{ $student->name }}</h1><p>{{ $student->institution ?: 'Tagore Institution' }} · A simple, complete view of the student's school journey.</p><div class="tg-hero-actions"><a class="tg-btn primary" href="{{ route('tagore.fees.student',$student->id) }}">View fees</a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">Back to home</a></div></section>
<div class="tg-grid">
<div class="tg-card tg-kpi"><div class="tg-kpi-label">Fee outstanding</div><div class="tg-kpi-value">₹{{ number_format($fees->sum('outstanding_amount'),0) }}</div><div class="tg-kpi-meta">{{ $fees->whereIn('status',['pending','partial','overdue'])->count() }} open items</div></div>
<div class="tg-card tg-kpi"><div class="tg-kpi-label">Fee paid</div><div class="tg-kpi-value">₹{{ number_format($fees->sum('paid_amount'),0) }}</div><div class="tg-kpi-meta">Recorded payments</div></div>
<div class="tg-card tg-kpi"><div class="tg-kpi-label">Attendance</div><div class="tg-kpi-value">{{ $attendancePercent === null ? '—' : $attendancePercent.'%' }}</div><div class="tg-kpi-meta">{{ $attendance && $attendance->total ? ($attendance->present ?: 0).' of '.$attendance->total.' present' : 'No records yet' }}</div></div>
<div class="tg-card tg-kpi"><div class="tg-kpi-label">Published results</div><div class="tg-kpi-value">{{ $results->count() }}</div><div class="tg-kpi-meta">Available for review</div></div>
</div>
<section class="tg-section tg-three" aria-label="Student identity and family details">
  <div class="tg-card" style="padding:16px">
    <div class="tg-section-head"><div><h2>Personal details</h2><p>Identity and contact information on the student record</p></div></div>
    <div class="tg-list">
      <div class="tg-list-item"><span class="tg-list-meta">Admission number</span><strong>{{ $student->registration_number ?: '—' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Date of birth</span><strong>{{ $student->date_of_birth ? \Carbon\Carbon::parse($student->date_of_birth)->format('d M Y') : '—' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Gender</span><strong>{{ $student->gender ?: '—' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Blood group</span><strong>{{ $student->blood_group ?: '—' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Phone / email</span><strong>{{ $student->mobile_no ?: '—' }}{{ $student->email ? ' · '.$student->email : '' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Address</span><strong>{{ trim(($student->address ?: '').' '.($student->pincode ?: '')) ?: '—' }}</strong></div>
    </div>
  </div>
  <div class="tg-card" style="padding:16px">
    <div class="tg-section-head"><div><h2>Academic placement</h2><p>Current student academic mapping</p></div></div>
    <div class="tg-list">
      <div class="tg-list-item"><span class="tg-list-meta">Institution</span><strong>{{ $student->institution ?: '—' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Class / section</span><strong>{{ $student->class_name ?: 'Not mapped' }}{{ $student->section_name ? ' · '.$student->section_name : '' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Roll number</span><strong>{{ $student->roll_number ?: '—' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">ID card number</span><strong>{{ $student->id_card_number ?: '—' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Board registration</span><strong>{{ $student->board_registration_number ?: '—' }}</strong></div>
      <div class="tg-list-item"><span class="tg-list-meta">Mother tongue</span><strong>{{ $student->mother_tongue ?: '—' }}</strong></div>
    </div>
  </div>
  <div class="tg-card" style="padding:16px">
    <div class="tg-section-head"><div><h2>Parents & guardians</h2><p>Linked family contacts</p></div><span class="tg-status">{{ $parents->count() }} linked</span></div>
    @forelse($parents as $parent)
      <div class="tg-list-item">
        <div><div class="tg-list-title">{{ $parent->name }}</div><div class="tg-list-meta">{{ $parent->mobile_no ?: 'No phone recorded' }}{{ $parent->email ? ' · '.$parent->email : '' }}</div></div>
      </div>
    @empty
      <div class="tg-empty"><strong>No linked parent account</strong><span>Link a parent account to keep family communication and fee visibility together.</span></div>
    @endforelse
  </div>
</section>
<section class="tg-section tg-two">
<div class="tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Fee activity</h2><p>Current obligations and payment status</p></div></div>
@if($fees->isEmpty())<div class="tg-empty"><strong>No fee obligations</strong><span>No fee records have been published for this student.</span></div>
@else<div style="overflow:auto"><table class="table"><tr><th>Due</th><th>Amount</th><th>Paid</th><th>Balance</th><th>Status</th></tr>@foreach($fees->take(10) as $fee)<tr><td>{{ $fee->due_date ?: '—' }}</td><td>₹{{ number_format($fee->net_amount,0) }}</td><td>₹{{ number_format($fee->paid_amount,0) }}</td><td>₹{{ number_format($fee->outstanding_amount,0) }}</td><td><span class="tg-status {{ in_array($fee->status,['overdue','pending']) ? 'warning' : 'success' }}">{{ ucfirst($fee->status) }}</span></td></tr>@endforeach</table></div>@endif</div>
<div class="tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Attendance</h2><p>Recorded school sessions</p></div></div><div style="font-size:38px;font-weight:850;letter-spacing:-1px">{{ $attendancePercent === null ? '—' : $attendancePercent.'%' }}</div><div class="tg-kpi-meta">{{ $attendance && $attendance->total ? ($attendance->present ?: 0).' present out of '.$attendance->total.' recorded sessions' : 'Attendance data will appear here.' }}</div><div class="tg-alert" style="margin-top:18px">Attendance is calculated from the school's recorded attendance data.</div></div>
</section>
<section class="tg-section tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Results</h2><p>Published examination performance</p></div></div>
@if($results->isEmpty())<div class="tg-empty"><strong>No published results yet</strong><span>Results will appear here after the school publishes them.</span></div>
@else<div style="overflow:auto"><table class="table"><tr><th>Exam</th><th>Subject</th><th>Marks</th><th>Grade</th></tr>@foreach($results as $result)<tr><td>{{ $result->exam_name }}</td><td>{{ $result->subject }}</td><td>{{ $result->marks }}/{{ $result->max_marks }}</td><td>{{ $result->grade ?: '—' }}</td></tr>@endforeach</table></div>@endif</section>
<section class="tg-section tg-two">
<div class="tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Feedback history</h2><p>Conversations raised with the school</p></div></div>@if($feedback->isEmpty())<div class="tg-empty"><strong>No feedback yet</strong><span>Use the form to contact the school about this student.</span></div>@else<div class="tg-list">@foreach($feedback->take(8) as $item)<div class="tg-list-item"><div><div class="tg-list-title">{{ $item->subject }}</div><div class="tg-list-meta">{{ $item->category_name ?: 'General' }} · {{ $item->created_at }}</div></div><span class="tg-status">{{ ucfirst($item->status) }}</span></div>@endforeach</div>@endif</div>
<div class="tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Contact school</h2><p>Send a message about {{ $student->name }}</p></div></div><form method="post" action="{{ route('tagore.feedback.submit', $student->id) }}">@csrf<div class="tg-field"><label>Subject</label><input name="subject" required maxlength="150" placeholder="What would you like to discuss?"></div><div class="tg-field" style="margin-top:10px"><label>Message</label><textarea name="message" required maxlength="5000" rows="5" placeholder="Write your message…"></textarea></div><button type="submit" style="margin-top:10px">Send to school</button></form></div>
</section>
<section class="tg-section tg-card" style="padding:18px">
<div class="tg-section-head"><div><h2>Homework timeline</h2><p>Published assignments, submissions and teacher feedback</p></div></div>
@if($homework->isEmpty())<div class="tg-empty"><strong>No homework records</strong><span>Published assignments will appear here with their submission status.</span></div>
@else<div style="overflow:auto"><table class="table"><tr><th>Assignment</th><th>Subject</th><th>Due</th><th>Submitted</th><th>Marks</th><th>Status</th></tr>
@foreach($homework as $item)<tr><td>{{ \Illuminate\Support\Str::limit(strip_tags($item->description ?: 'Homework'), 90) }}</td><td>{{ $item->subject_name ?: '—' }}</td><td>{{ $item->submission_date ?: '—' }}</td><td>{{ $item->submitted_on ?: 'Not submitted' }}</td><td>{{ $item->marks_obtained !== null ? $item->marks_obtained.' / '.$item->max_marks : '—' }}</td><td>{{ $item->submission_status ? ucfirst($item->submission_status) : 'Pending' }} @if($item->teacher_feedback)<small class="d-block text-muted">{{ \Illuminate\Support\Str::limit($item->teacher_feedback, 100) }}</small>@endif</td></tr>@endforeach</table></div>@endif
</section>

<section class="tg-section tg-two">
<div class="tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Document timeline</h2><p>Student-owned records and latest versions</p></div></div>
@if($documents->isEmpty())<div class="tg-empty"><strong>No student documents</strong><span>Identity, certificates and other student records will appear here when uploaded.</span></div>
@else<div class="tg-list">@foreach($documents as $document)<div class="tg-list-item"><div><div class="tg-list-title">{{ $document->title }}</div><div class="tg-list-meta">{{ ucfirst(str_replace('_',' ',$document->document_type)) }} · Version {{ $document->version }} · {{ $document->updated_at }}</div></div><a class="tg-btn" href="{{ route('tagore.students.documents.download', [$student->id, $document->id]) }}">Download</a></div>@endforeach</div>@endif
</div>
<div class="tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Student lifecycle</h2><p>Promotions, transfers, withdrawals, re-admissions and reversals</p></div></div>
@if($lifecycleActions->isEmpty() && $lifecycleEvents->isEmpty())<div class="tg-empty"><strong>No lifecycle actions recorded</strong><span>Approved student lifecycle actions will be retained in this timeline.</span></div>
@else<div class="tg-list">
@foreach($lifecycleActions as $action)<div class="tg-list-item"><div><div class="tg-list-title">{{ ucfirst(str_replace('_',' ',$action->action_type)) }} · {{ $action->effective_on }}</div><div class="tg-list-meta">{{ $action->reason }} · By {{ $action->actor_name ?: 'Former staff' }} · {{ $action->created_at }}</div></div><span class="tg-status">Audited</span></div>@endforeach
@foreach($lifecycleEvents as $event)<div class="tg-list-item"><div><div class="tg-list-title">{{ ucfirst(str_replace('_',' ',$event->event_type)) }}</div><div class="tg-list-meta">{{ $event->created_at }} · Academic year {{ $event->source_academic_year_id }} → {{ $event->target_academic_year_id }}</div></div><span class="tg-status">Recorded</span></div>@endforeach
</div>@endif</div>
</section>

@if($canViewHealth)
<section class="tg-section tg-card" style="padding:18px">
<div class="tg-section-head"><div><h2>Health & wellness</h2><p>Private, dated school health observations. BMI is calculated only when both height and weight are recorded.</p></div></div>
@if($healthRecords->isEmpty())<div class="tg-empty"><strong>No health observations recorded</strong><span>Screening measurements and observations will appear here when entered by authorised staff.</span></div>
@else<div style="overflow:auto"><table class="table"><thead><tr><th>Date</th><th>Height</th><th>Weight</th><th>BMI</th><th>Vision (L / R)</th><th>Dental</th><th>Examiner</th></tr></thead><tbody>
@foreach($healthRecords as $record)<tr><td>{{ $record->measured_on }}</td><td>{{ $record->height_cm !== null ? $record->height_cm.' cm' : '—' }}</td><td>{{ $record->weight_kg !== null ? $record->weight_kg.' kg' : '—' }}</td><td>{{ $record->bmi !== null ? number_format((float) $record->bmi, 2) : '—' }}</td><td>{{ $record->vision_left ?: '—' }} / {{ $record->vision_right ?: '—' }}</td><td>{{ $record->dental_status ?: '—' }}</td><td>{{ $record->examiner_name ?: '—' }}</td></tr>
@if($record->notes)<tr><td colspan="7"><small>{{ $record->notes }}</small></td></tr>@endif
@endforeach</tbody></table></div>@endif
@if($canManageHealth)
<form method="POST" action="{{ route('tagore.students.health-records.store', $student->id) }}" class="mt-3">@csrf
<div class="row g-2"><div class="col-md-3"><label class="form-label">Screening date</label><input class="form-control" type="date" name="measured_on" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required></div>
<div class="col-md-2"><label class="form-label">Height (cm)</label><input class="form-control" type="number" name="height_cm" min="30" max="250" step="0.01"></div>
<div class="col-md-2"><label class="form-label">Weight (kg)</label><input class="form-control" type="number" name="weight_kg" min="1" max="300" step="0.01"></div>
<div class="col-md-2"><label class="form-label">Vision left</label><input class="form-control" name="vision_left" maxlength="40" placeholder="e.g. 6/6"></div>
<div class="col-md-2"><label class="form-label">Vision right</label><input class="form-control" name="vision_right" maxlength="40" placeholder="e.g. 6/9"></div>
<div class="col-md-3"><label class="form-label">Dental observation</label><input class="form-control" name="dental_status" maxlength="100"></div>
<div class="col-md-3"><label class="form-label">Examiner</label><input class="form-control" name="examiner_name" maxlength="150"></div>
<div class="col-12"><label class="form-label">Notes / follow-up</label><textarea class="form-control" name="notes" rows="2" maxlength="3000"></textarea></div>
<div class="col-12"><button type="submit">Save health observation</button></div></div></form>
@endif
<p class="text-muted small mt-2">This is a school record, not a diagnosis. Clinical interpretation and treatment remain with qualified healthcare professionals.</p>
</section>
@endif

<section class="tg-section tg-two">
<div class="tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Hostel & boarding</h2><p>Room allocation, daily roll call and outpass history</p></div></div>
@if(!$hostelAllocation && $hostelRollCalls->isEmpty() && $hostelOutpasses->isEmpty())<div class="tg-empty"><strong>No hostel records</strong><span>Hostel activity will appear here if the student is a resident.</span></div>
@else
@if($hostelAllocation)<div class="tg-alert"><strong>{{ $hostelAllocation->hostel_name }} · Room {{ $hostelAllocation->room_no }}</strong><br>Bed {{ $hostelAllocation->bed_no }} · Checked in {{ $hostelAllocation->check_in }}</div>@endif
<div class="tg-list">@foreach($hostelRollCalls as $call)<div class="tg-list-item"><div><div class="tg-list-title">{{ ucfirst($call->session) }} roll call</div><div class="tg-list-meta">{{ $call->attendance_date }} · {{ $call->remarks ?: 'No remarks' }}</div></div><span class="tg-status {{ $call->status === 'present' ? 'success' : 'warning' }}">{{ ucfirst($call->status) }}</span></div>@endforeach
@foreach($hostelOutpasses as $pass)<div class="tg-list-item"><div><div class="tg-list-title">{{ $pass->purpose }}</div><div class="tg-list-meta">{{ $pass->departure_at }} → {{ $pass->expected_return_at }}</div></div><span class="tg-status">{{ ucfirst($pass->status) }}</span></div>@endforeach</div>
@endif</div>
<div class="tg-card" style="padding:18px"><div class="tg-section-head"><div><h2>Emergency contacts</h2><p>Verified family contacts and authorised collection persons</p></div></div>
@if($emergencyContacts->isEmpty())<div class="tg-empty"><strong>No emergency contacts added</strong><span>Add the people the institution should contact in an emergency.</span></div>@else
<div class="tg-list">@foreach($emergencyContacts as $contact)<div class="tg-list-item"><div><div class="tg-list-title">{{ $contact->contact_name }} · {{ $contact->relationship }}</div><div class="tg-list-meta">{{ $contact->phone }} @if($contact->alternate_phone) · Alt {{ $contact->alternate_phone }} @endif @if($contact->can_pickup) · Authorised pickup @endif</div></div><form method="POST" action="{{ route('tagore.students.emergency-contacts.delete', [$student->id, $contact->id]) }}">@csrf @method('DELETE')<button class="tg-btn" type="submit">Deactivate</button></form></div>@endforeach</div>@endif
@if($roles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','TEACHER','HOSTEL_SUPERINTENDENT','WARDEN','PARENT','STUDENT'])->isNotEmpty())
<form method="POST" action="{{ route('tagore.students.emergency-contacts.store', $student->id) }}" class="mt-3">@csrf
<div class="row g-2"><div class="col-md-6"><label class="form-label">Contact name</label><input class="form-control" name="contact_name" maxlength="150" required></div><div class="col-md-6"><label class="form-label">Relationship</label><input class="form-control" name="relationship" maxlength="50" placeholder="Mother, father, guardian…" required></div>
<div class="col-md-6"><label class="form-label">Phone</label><input class="form-control" name="phone" maxlength="30" required></div><div class="col-md-6"><label class="form-label">Alternate phone</label><input class="form-control" name="alternate_phone" maxlength="30"></div>
<div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="email" maxlength="190"></div><div class="col-md-3"><label class="form-label">Priority</label><select class="form-select" name="priority"><option value="1">1 · Primary</option><option value="2">2</option><option value="3">3</option><option value="4">4</option><option value="5">5</option></select></div>
<div class="col-md-3 d-flex align-items-end"><label class="form-check"><input class="form-check-input" type="checkbox" name="can_pickup" value="1"> Authorised pickup</label></div>
<div class="col-12"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2" maxlength="2000"></textarea></div><div class="col-12"><button type="submit">Save emergency contact</button></div></div>
</form>@endif
</div>
</section>
</main></div></body></html>