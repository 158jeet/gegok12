@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<style>
.tg-table-wrap{width:100%!important;max-width:100%!important;min-width:0!important;overflow-x:auto!important;-webkit-overflow-scrolling:touch!important}.tg-table-wrap>table{min-width:720px;max-width:none}
@media (max-width:760px){.tg-form{grid-template-columns:1fr!important;min-width:0!important}.tg-form>button{grid-column:1/-1!important;align-self:start!important;justify-self:start!important;width:max-content!important;height:max-content!important;min-height:0!important;max-height:none!important}.tg-form .tg-grid,.tg-form .tg-field{min-width:0!important}.tg-form input,.tg-form select,.tg-form textarea{width:100%!important;max-width:100%!important;min-width:0!important}}
</style>
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Payroll & HR</span></div></div><div><a class="tg-btn" href="{{ route('tagore.payroll.my-payslips') }}">My payslips</a> <a class="tg-btn" href="{{ route('tagore.operations.index',['module'=>'payroll']) }}">Operations</a></div></header>
@if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Faculty Management</span><h1>Payroll</h1><p>Policy-driven PF / ESI / TDS, optional attendance proration, independent approval, payslips and payment closure.</p></div></section>
<section class="tg-card"><h2>Statutory & attendance policy</h2><p>Rates and wage limits are institution-specific and effective-dated. Verify the current legal settings with your payroll professional before approving a policy. Payroll uses only an approved policy effective for the selected month.</p>
@if($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->contains('HR'))<form class="tg-form" method="POST" action="{{ route('tagore.payroll.policy.store') }}">@csrf<div class="tg-grid">
<label class="tg-field"><span>Institution</span><select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Effective from</span><input type="date" name="effective_from" value="{{ today()->toDateString() }}" required></label>
<label class="tg-field"><span>PF rate (%)</span><input type="number" name="pf_rate" min="0" max="100" step="0.01" value="12" required></label>
<label class="tg-field"><span>PF wage cap (₹)</span><input type="number" name="pf_wage_cap" min="0" step="0.01" value="15000" required></label>
<label class="tg-field"><span>ESI rate (%)</span><input type="number" name="esi_rate" min="0" max="100" step="0.01" value="0" required></label>
<label class="tg-field"><span>ESI wage eligibility limit (₹)</span><input type="number" name="esi_wage_limit" min="0" step="0.01" value="21000" required></label>
<label class="tg-field"><span>Attendance proration default</span><select name="attendance_proration_default"><option value="0">Disabled</option><option value="1">Enabled</option></select></label>
<label class="tg-field"><span>Policy notes</span><input name="notes" maxlength="500"></label>
</div><button class="tg-btn primary">Save policy draft</button></form>@endif
<div class="tg-table-wrap"><table><thead><tr><th>Institution</th><th>Effective from</th><th>PF</th><th>ESI</th><th>Attendance</th><th>Status</th><th>Approval</th></tr></thead><tbody>@forelse($policies as $policy)<tr><td>{{ optional($institutions->firstWhere('id',$policy->institution_id))->display_name }}</td><td>{{ $policy->effective_from }}</td><td>{{ $policy->pf_rate }}% / ₹{{ number_format($policy->pf_wage_cap,2) }}</td><td>{{ $policy->esi_rate }}% / ₹{{ number_format($policy->esi_wage_limit,2) }}</td><td>{{ $policy->attendance_proration_default ? 'Prorate' : 'No proration' }}</td><td>{{ strtoupper($policy->status) }}</td><td>@if($policy->status==='draft' && (int)$policy->created_by !== (int)auth()->id() && ($roles->contains('OWNER') || $roles->contains('ACCOUNTS')))<form method="POST" action="{{ route('tagore.payroll.policy.approve',$policy->id) }}">@csrf @method('PATCH')<button class="tg-btn">Approve policy</button></form>@else{{ $policy->approved_at ?: 'Awaiting independent approval' }}@endif</td></tr>@empty<tr><td colspan="7">No payroll policy versions recorded.</td></tr>@endforelse</tbody></table></div></section>
<section class="tg-card">
<h2>Generate payroll</h2>
<p>Use the employee IDs below. Omit PF / ESI rates to use the approved effective-dated policy. Set <code>attendance_proration</code> per employee only when overriding the policy default; attendance is calculated from recorded forenoon / afternoon sessions. If no attendance rows exist for the month, full salary is retained and the snapshot flags the fallback.</p>
<div class="tg-table-wrap"><table><thead><tr><th>Employee ID</th><th>Name</th><th>Email</th></tr></thead><tbody>@foreach($employees as $employee)<tr><td>{{ $employee->id }}</td><td>{{ $employee->name }}</td><td>{{ $employee->email }}</td></tr>@endforeach</tbody></table></div>
<form class="tg-form" method="POST" action="{{ route('tagore.payroll.generate') }}">@csrf
<div class="tg-grid">
<label class="tg-field"><span>Institution</span><select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Month</span><input type="month" name="month" value="{{ now()->format('Y-m') }}" required></label>
<label class="tg-field" style="grid-column:1/-1"><span>Employees JSON</span><textarea name="employees_json" rows="10" required placeholder='[{"employee_id":123,"basic_salary":30000,"allowances":{"HRA":5000,"TA":2000},"tds":1000,"other_deductions":0,"attendance_proration":true}]'></textarea></label>
</div>
<button class="tg-btn primary">Generate payroll</button>
</form>
</section>
<section class="tg-card"><div class="tg-card-head"><div><h2>Payroll runs</h2><p>{{ $runs->count() }} latest runs</p></div></div>
<div class="tg-table-wrap"><table><thead><tr><th>Month</th><th>Institution</th><th>Status</th><th>Gross</th><th>Deductions</th><th>Net</th><th>Actions</th></tr></thead><tbody>
@forelse($runs as $run)<tr><td>{{ $run->month }}</td><td>{{ optional($institutions->firstWhere('id',$run->institution_id))->display_name }}</td><td>{{ $run->status }}</td><td>₹{{ number_format($run->gross_total,2) }}</td><td>₹{{ number_format($run->deduction_total,2) }}</td><td>₹{{ number_format($run->net_total,2) }}</td><td>
@if($run->status==='processed')<form method="POST" action="{{ route('tagore.payroll.approve',$run->id) }}" style="display:inline">@csrf @method('PATCH')<button class="tg-btn">Approve</button></form>@endif
@if($run->status==='approved')<form method="POST" action="{{ route('tagore.payroll.paid',$run->id) }}" style="display:inline">@csrf @method('PATCH')<button class="tg-btn primary">Mark paid</button></form>@endif
@if($run->status==='paid' && (int)$run->generated_by !== (int)auth()->id() && (int)($run->approved_by ?? 0) !== (int)auth()->id() && ($roles->contains('OWNER') || $roles->contains('ACCOUNTS')))<form method="POST" action="{{ route('tagore.payroll.close',$run->id) }}" style="display:inline">@csrf @method('PATCH')<button class="tg-btn primary">Close payroll</button></form>@endif
</td></tr>@empty<tr><td colspan="7">No payroll runs yet.</td></tr>@endforelse
</tbody></table></div></section>
</div></div>
@endsection
