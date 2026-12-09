<x-layouts.app>
<div class="container py-4">
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3"><div><h1 class="mb-1">Attendance corrections</h1><p class="text-muted mb-0">Parent / student requests require independent Principal, Coordinator or Owner approval. Original attendance remains unchanged until approval.</p></div>@if($isParent)<a class="btn btn-outline-primary" href="{{ route('tagore.parent.dashboard') }}">Parent home</a>@endif</div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@if(!$isManager)
<div class="card p-3 mb-4"><h5>Request an attendance correction</h5>
<form method="POST" action="{{ route('tagore.attendance.corrections.store') }}" class="row g-3">@csrf
<div class="col-md-6"><label class="form-label">Attendance record</label><select name="attendance_id" class="form-select" required><option value="">Choose record</option>@foreach($attendanceRecords as $record)<option value="{{ $record->id }}">{{ $record->student_name }} — {{ $record->institution_name }} — {{ \Carbon\Carbon::parse($record->date)->format('d M Y') }} / {{ ucfirst($record->session) }} — {{ $record->status ? 'Present' : 'Absent' }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Correct status</label><select name="requested_status" class="form-select" required><option value="1">Present</option><option value="0">Absent</option></select></div>
<div class="col-md-3"><label class="form-label">Absence reason (if absent)</label><select name="requested_reason_id" class="form-select"><option value="">Select reason</option>@foreach($reasons as $reason)<option value="{{ $reason->id }}">{{ $reason->title }}</option>@endforeach</select></div>
<div class="col-12"><label class="form-label">Explanation / evidence reference</label><textarea name="requested_remarks" class="form-control" rows="2" maxlength="1000"></textarea></div>
<div class="col-12"><button class="btn btn-primary">Submit for review</button></div>
</form></div>
@endif
@if($isManager)
<div class="card p-3 mb-4"><h5>Pending approval queue</h5><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Student</th><th>Institution</th><th>Attendance</th><th>Current</th><th>Requested</th><th>Requested by</th><th>Reason / remarks</th><th>Decision</th></tr></thead><tbody>
@forelse($correctionRequests->where('status','pending') as $item)<tr><td>{{ $item->student_name }} (#{{ $item->student_id }})</td><td>{{ $item->institution_name }}</td><td>{{ $item->attendance_id }}</td><td>{{ $item->original_status ? 'Present' : 'Absent' }}</td><td>{{ $item->requested_status ? 'Present' : 'Absent' }}</td><td>{{ $item->requester_name }}</td><td>{{ $item->requested_remarks ?: '—' }}</td><td><form method="POST" action="{{ route('tagore.attendance.corrections.decide',$item->id) }}" class="d-grid gap-1">@csrf @method('PATCH')<input type="hidden" name="decision" value="approved"><input class="form-control form-control-sm" name="decision_notes" placeholder="Approval note"><button class="btn btn-sm btn-success">Approve</button></form><form method="POST" action="{{ route('tagore.attendance.corrections.decide',$item->id) }}" class="d-grid gap-1 mt-1">@csrf @method('PATCH')<input type="hidden" name="decision" value="rejected"><input class="form-control form-control-sm" name="decision_notes" placeholder="Rejection reason"><button class="btn btn-sm btn-outline-danger">Reject</button></form></td></tr>
@empty<tr><td colspan="8" class="text-muted">No pending correction requests.</td></tr>@endforelse
</tbody></table></div></div>
@endif
<div class="card p-3"><h5>Correction history</h5><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Student</th><th>Attendance</th><th>Original</th><th>Requested</th><th>Status</th><th>Decided by</th><th>Decision note</th><th>Submitted</th></tr></thead><tbody>
@forelse($correctionRequests as $item)<tr><td>{{ $item->student_name }}</td><td>#{{ $item->attendance_id }} / {{ $item->institution_name }}</td><td>{{ $item->original_status ? 'Present' : 'Absent' }}</td><td>{{ $item->requested_status ? 'Present' : 'Absent' }}</td><td>{{ strtoupper($item->status) }}</td><td>{{ $item->decider_name ?: '—' }}</td><td>{{ $item->decision_notes ?: '—' }}</td><td>{{ $item->created_at }}</td></tr>
@empty<tr><td colspan="8" class="text-muted">No correction requests found.</td></tr>@endforelse
</tbody></table></div></div>
</div>
</x-layouts.app>