<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Student Import Centre · TagoreK12</title>
<link rel="stylesheet" href="{{ asset('tagore-erp.css') }}?v=20261214-visual-system1">
<style>
.tg-app,.tg-shell{min-width:0;max-width:100%;overflow-x:clip}.tg-card,.tg-grid>*,.tg-table-wrap{min-width:0;max-width:100%}
.tg-table-wrap{width:100%;overflow-x:auto;overscroll-behavior-x:contain}
.tg-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.tg-field{display:grid;gap:6px}.tg-field input,.tg-field select{width:100%;min-width:0}
.tg-message{padding:12px 14px;border-radius:10px;margin:12px 0}.tg-message.success{background:#eaf8ef;color:#14532d}.tg-message.error{background:#fff1f0;color:#991b1b}.tg-message.warning{background:#fff7e6;color:#854d0e}.tg-status{display:inline-block;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700}.tg-status.success{background:#eaf8ef;color:#14532d}.tg-status.warning{background:#fff7e6;color:#854d0e}
.tg-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.tg-pill{display:inline-block;padding:5px 9px;border-radius:999px;background:#eef2f7;font-size:12px}
@media(max-width:680px){.tg-form-grid{grid-template-columns:minmax(0,1fr)}}
</style>
<link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div>
<div class="tg-app"><div class="tg-shell">
@include('tagore.partials.workspace-navigation')
<header class="tg-header"><div><span class="tg-eyebrow">Tagore Group · Data onboarding</span><h1>Student import centre</h1><p>Preview every row, validate class and parent mapping, then approve the entire workbook as one database transaction.</p></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.students.lifecycle.index') }}">Student lifecycle</a><a class="tg-btn" href="{{ route('tagore.student-import.index') }}">Import home</a></div></header>

@if(session('success'))<div class="tg-message success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-message error"><strong>Action not completed</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif

<section class="tg-card">
<h2>Upload workbook for preview</h2>
<p>Accepted formats: XLSX, XLS or CSV. No student or parent account is created during preview.</p>
<div class="tg-actions"><a class="tg-btn" href="{{ asset('templates/tagore-student-import-template.csv') }}" download>Download CSV template</a><span class="tg-pill">20 MB maximum</span><span class="tg-pill">One institution per batch</span></div>
<form method="POST" action="{{ route('tagore.student-import.preview') }}" enctype="multipart/form-data" class="tg-form-grid">@csrf
<label class="tg-field"><span>Institution</span><select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected(old('institution_id') == $institution->id)>{{ $institution->display_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Student workbook</span><input type="file" name="workbook" accept=".xlsx,.xls,.csv" required></label>
<div class="tg-actions" style="grid-column:1/-1"><button class="tg-btn primary">Preview workbook</button></div>
</form>
<p class="muted">Required columns: firstname, lastname, mobile_no, gender, date_of_birth, joining_date, class, section, admission_number, parent_firstname and parent_mobile_no. Dates may be Excel dates or parseable date strings. Admission numbers must be unique within the institution. Imported student and newly created parent accounts receive random non-default password hashes; the Owner must provision or reset login credentials through the account controls.</p>
</section>

@if($batch)
<section class="tg-card">
<div class="tg-actions" style="justify-content:space-between"><div><h2>Batch #{{ $batch->id }} · {{ $batch->original_name }}</h2><p>{{ $batch->institution_id }} · Created {{ $batch->created_at }}</p></div><span class="tg-pill">{{ strtoupper($batch->status) }}</span></div>
<div class="tg-grid">
<div class="tg-card"><span class="tg-eyebrow">Rows reviewed</span><h2>{{ $batch->row_count }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Ready to import</span><h2>{{ $batch->valid_rows }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Invalid rows</span><h2>{{ $batch->invalid_rows }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Available capacity</span><h2>{{ $batch->available_capacity }}</h2></div>
</div>
@if($batch->status === 'applied')<div class="tg-message success">This batch was applied by user #{{ $batch->applied_by }} at {{ $batch->applied_at }}. It cannot be applied again.</div>
@elseif($batch->status === 'failed')<div class="tg-message error">Batch failed and the database transaction was rolled back. {{ $batch->error_message }}</div>
@elseif($batch->invalid_rows > 0)<div class="tg-message error">Approval is disabled because {{ $batch->invalid_rows }} row(s) failed validation. Correct the source workbook and create a new preview.</div>
@elseif($batch->valid_rows < 1)<div class="tg-message warning">No valid student rows were found.</div>
@elseif($batch->valid_rows > $batch->available_capacity)<div class="tg-message warning">This batch exceeds available subscription capacity. No rows can be imported.</div>
@else<div class="tg-message success">All {{ $batch->valid_rows }} rows passed preview validation and fit within available capacity. Approval will create the students and parent links atomically.</div>
<form method="POST" action="{{ route('tagore.student-import.apply',$batch->id) }}">@csrf<button class="tg-btn primary">Approve and import all {{ $batch->valid_rows }} rows</button></form>
@endif

<h3>Validated student rows</h3><div class="tg-table-wrap"><table><thead><tr><th>Excel row</th><th>Student</th><th>Email</th><th>Admission no.</th><th>Class / section</th><th>Parent mobile</th><th>Parent action</th><th>Status</th></tr></thead><tbody>
@forelse(($preview['rows'] ?? []) as $row)<tr><td>{{ $row['row'] }}</td><td>{{ $row['student_name'] }}</td><td>{{ $row['student_email'] ?? '—' }}</td><td>{{ $row['admission_number'] }}</td><td>{{ $row['class'] }} / {{ $row['section'] }}</td><td>{{ $row['parent_mobile'] }}</td><td>{{ $row['parent_action'] }}</td><td>{{ strtoupper($row['status']) }}</td></tr>@empty<tr><td colspan="8">No valid rows.</td></tr>@endforelse
</tbody></table></div>

@if(!empty($preview['errors']))<h3>Rows requiring correction</h3><div class="tg-table-wrap"><table><thead><tr><th>Excel row</th><th>Reason</th></tr></thead><tbody>@foreach($preview['errors'] as $error)<tr><td>{{ $error['row'] ?? '—' }}</td><td>{{ $error['message'] ?? 'Invalid row' }}</td></tr>@endforeach</tbody></table></div>@endif
</section>
@endif

<section class="tg-card"><h2>Recent import batches</h2><div class="tg-table-wrap"><table><thead><tr><th>Batch</th><th>Institution</th><th>File</th><th>Rows</th><th>Status</th><th>Created</th><th></th></tr></thead><tbody>
@forelse($batches as $item)<tr><td>#{{ $item->id }}</td><td>{{ $item->institution_name }}</td><td>{{ $item->original_name }}</td><td>{{ $item->valid_rows }} ready / {{ $item->invalid_rows }} invalid</td><td>{{ strtoupper($item->status) }}</td><td>{{ $item->created_at }}</td><td><a href="{{ route('tagore.student-import.show',$item->id) }}">Open</a></td></tr>@empty<tr><td colspan="7">No import batches have been created.</td></tr>@endforelse
</tbody></table></div></section>
</div></div>
</body></html>
