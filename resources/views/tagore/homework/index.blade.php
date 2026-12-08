<x-layouts.app>
<div class="container py-4">
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3"><div><h1 class="mb-1">Homework & assignments</h1><p class="text-muted mb-0">Teacher assignment → Principal approval → student / parent submission → grading, feedback and re-attempts.</p></div>@if($isParent)<a class="btn btn-outline-primary" href="{{ route('tagore.parent.dashboard') }}">Parent home</a>@endif</div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

@if($isManager || $isTeacher)
<div class="card p-3 mb-4"><h5>Create homework</h5><form method="POST" action="{{ route('tagore.homework.store') }}" class="row g-3">@csrf
<div class="col-md-3"><label class="form-label">Institution</label><select name="institution_id" class="form-select" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Academic year</label><select name="academic_year_id" class="form-select" required>@foreach($academicYears as $year)<option value="{{ $year->id }}">School #{{ $year->school_id }} — {{ $year->name }} (#{{ $year->id }})</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Class / section</label><select name="standard_link_id" class="form-select" required>@foreach($classLinks as $link)<option value="{{ $link->id }}">School #{{ $link->school_id }} — Class {{ $link->standard_id }} / Section {{ $link->section_id }} (Year #{{ $link->academic_year_id }})</option>@endforeach</select></div>
<div class="col-md-3"><label class="form-label">Subject</label><select name="subject_id" class="form-select"><option value="">General</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }} (School #{{ $subject->school_id }})</option>@endforeach</select></div>
@if($isManager)<div class="col-md-3"><label class="form-label">Assigned teacher</label><select name="teacher_id" class="form-select"><option value="">Class teacher</option>@foreach($teachers as $teacher)<option value="{{ $teacher->id }}">{{ $teacher->name }} (Institution #{{ $teacher->institution_id }})</option>@endforeach</select></div>@endif
<div class="col-12"><label class="form-label">Instructions / assignment</label><textarea name="description" class="form-control" rows="3" maxlength="10000" required></textarea></div>
<div class="col-md-3"><label class="form-label">Publish date</label><input type="date" name="date" class="form-control" value="{{ today()->toDateString() }}" required></div>
<div class="col-md-3"><label class="form-label">Submission due date</label><input type="date" name="submission_date" class="form-control" value="{{ today()->addDays(3)->toDateString() }}" min="{{ today()->toDateString() }}" required></div>
<div class="col-md-3"><label class="form-label">Maximum marks</label><input type="number" name="max_marks" class="form-control" min="0.01" step="0.01" value="100" required></div>
<div class="col-md-3 d-flex align-items-end"><button class="btn btn-primary">Save draft for approval</button></div>
</form></div>
@endif

<section class="card p-3 mb-4"><h5>Assignments</h5>
<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Assignment</th><th>Institution / class</th><th>Subject / teacher</th><th>Dates</th><th>Marks</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($homeworks as $homework)<tr><td>#{{ $homework->id }}<div>{{ $homework->description }}</div></td><td>{{ $homework->institution_name }}<div class="text-muted small">Class link #{{ $homework->standardLink_id }}</div></td><td>{{ $homework->subject_name ?: 'General' }}<div class="text-muted small">{{ $homework->teacher_name ?: 'Class teacher' }}</div></td><td>{{ $homework->date ? \Carbon\Carbon::parse($homework->date)->format('d M Y') : '—' }}<div class="text-muted small">Due {{ $homework->submission_date ? \Carbon\Carbon::parse($homework->submission_date)->format('d M Y') : '—' }}</div></td><td>{{ number_format($homework->max_marks,2) }}</td><td>{{ strtoupper($homework->status) }} @if($homework->approval_status)<div class="text-muted small">Approval: {{ $homework->approval_status }}</div>@endif</td><td>
@if($isManager && $homework->status==='draft' && (int)$homework->created_by !== (int)auth()->id())
<form method="POST" action="{{ route('tagore.homework.decide',$homework->id) }}" class="d-grid gap-1">@csrf @method('PATCH')<input type="hidden" name="decision" value="approved"><button class="btn btn-sm btn-success">Approve & publish</button></form>
<form method="POST" action="{{ route('tagore.homework.decide',$homework->id) }}" class="d-grid gap-1 mt-1">@csrf @method('PATCH')<input type="hidden" name="decision" value="rejected"><input name="comments" class="form-control form-control-sm" placeholder="Rejection note"><button class="btn btn-sm btn-outline-danger">Reject</button></form>
@endif
@if(($isParent || $isStudent) && $homework->status==='publish')
<form method="POST" action="{{ route('tagore.homework.submit',$homework->id) }}" enctype="multipart/form-data" class="d-grid gap-1">@csrf
@if($isParent)<select name="student_id" class="form-select form-select-sm" required>@foreach($children as $child)<option value="{{ $child->id }}">{{ $child->name }}</option>@endforeach</select>@endif
<textarea name="submission_text" class="form-control form-control-sm" rows="2" placeholder="Write your answer / response"></textarea><input type="file" name="attachment" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"><button class="btn btn-sm btn-primary">Submit homework</button></form>
@endif
</td></tr>
@empty<tr><td colspan="7" class="text-muted">No homework assignments found for your role / institution.</td></tr>@endforelse
</tbody></table></div></section>

<section class="card p-3"><h5>Student submissions, grading & feedback</h5><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Student</th><th>Assignment</th><th>Submitted</th><th>Attempt</th><th>Status</th><th>Score / feedback</th><th>Attachments</th><th>Teacher action</th></tr></thead><tbody>
@forelse($submissions as $submission)<tr><td>{{ $submission->student_name }} (#{{ $submission->user_id }})</td><td>#{{ $submission->homework_id }}<div class="text-muted small">{{ $submission->homework_description }}</div></td><td>{{ $submission->submitted_on }} @if($submission->late_submission)<span class="badge bg-warning text-dark">Late</span>@endif</td><td>{{ $submission->attempt_number }}</td><td>{{ strtoupper($submission->status) }}</td><td>@if($submission->marks_obtained !== null){{ number_format($submission->marks_obtained,2) }} / {{ number_format($homeworks->firstWhere('id',$submission->homework_id)->max_marks ?? 100,2) }}@endif<div>{{ $submission->feedback }}</div></td><td>@php($files = json_decode((string)$submission->attachment,true) ?: [])@foreach($files as $fileIndex=>$file)<a href="{{ route('tagore.homework.attachment',[$submission->id,$fileIndex]) }}">File {{ $fileIndex+1 }}</a> @endforeach</td><td>
@if(($isManager || $isTeacher) && $submission->status==='unchecked')
<form method="POST" action="{{ route('tagore.homework.grade',$submission->id) }}" class="d-grid gap-1">@csrf @method('PATCH')<input type="number" name="marks_obtained" class="form-control form-control-sm" min="0" step="0.01" placeholder="Marks" required><textarea name="feedback" class="form-control form-control-sm" rows="2" placeholder="Feedback"></textarea><button class="btn btn-sm btn-success">Grade & notify</button></form>
@elseif(($isManager || $isTeacher) && $submission->status==='checked')
<form method="POST" action="{{ route('tagore.homework.reopen',$submission->id) }}" class="d-grid gap-1">@csrf @method('PATCH')<input name="reopen_reason" class="form-control form-control-sm" placeholder="Reason to reopen" required><button class="btn btn-sm btn-outline-warning">Reopen attempt</button></form>
@endif
</td></tr>
@empty<tr><td colspan="8" class="text-muted">No submissions yet.</td></tr>@endforelse
</tbody></table></div></section>
</div>
</x-layouts.app>