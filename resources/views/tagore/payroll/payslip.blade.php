<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $item->payslip_no }}</title>
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#17212b}h1{margin-bottom:4px}h2{margin-top:22px;font-size:15px}table{width:100%;border-collapse:collapse;margin-top:10px}td,th{border:1px solid #bbb;padding:7px;text-align:left}.right{text-align:right}.muted{color:#65717d}.total{font-weight:bold;background:#f1f4f7}
</style>
<link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
@include('tagore.partials.workspace-navigation')
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div>
<h1>Tagore Group — Salary Payslip</h1>
<p><strong>Institution:</strong> {{ $item->institution_name ?? 'Tagore Group' }}<br>
<strong>Employee:</strong> {{ $item->employee_name }}<br>
<strong>Email:</strong> {{ $item->email ?? '—' }}<br>
<strong>Month:</strong> {{ $item->month }}<br>
<strong>Payslip:</strong> {{ $item->payslip_no }}<br>
<strong>Payroll status:</strong> {{ strtoupper($item->run_status ?? $item->status) }}</p>

@php($earnings = json_decode((string) $item->earnings_json, true) ?: [])
@php($deductions = json_decode((string) $item->deductions_json, true) ?: [])
@php($attendance = $earnings['attendance'] ?? json_decode((string) ($item->attendance_snapshot_json ?? '{}'), true) ?: [])
<h2>Earnings</h2>
<table>
<tr><th>Description</th><th class="right">Amount</th></tr>
@if(isset($earnings['contract_basic_salary']))
<tr><td>Contract basic salary</td><td class="right">₹{{ number_format((float)$earnings['contract_basic_salary'],2) }}</td></tr>
@endif
<tr><td>Payable basic salary</td><td class="right">₹{{ number_format((float)$item->basic_salary,2) }}</td></tr>
@if(isset($earnings['prorated_allowances']) && is_array($earnings['prorated_allowances']))
@foreach($earnings['prorated_allowances'] as $name=>$amount)
<tr><td>Allowance — {{ $name }}</td><td class="right">₹{{ number_format((float)$amount,2) }}</td></tr>
@endforeach
@elseif(!isset($earnings['contract_basic_salary']))
@foreach($earnings as $name=>$amount)
@if(is_numeric($amount))<tr><td>{{ $name }}</td><td class="right">₹{{ number_format((float)$amount,2) }}</td></tr>@endif
@endforeach
@endif
<tr class="total"><th>Gross salary</th><th class="right">₹{{ number_format((float)$item->gross_amount,2) }}</th></tr>
</table>

<h2>Attendance snapshot</h2>
<table>
<tr><td>Present equivalent days</td><td class="right">{{ number_format((float)($attendance['present_equivalent_days'] ?? $item->attendance_days ?? 0),2) }}</td></tr>
<tr><td>Recorded working days</td><td class="right">{{ (int)($attendance['recorded_working_days'] ?? $item->working_days ?? 0) }}</td></tr>
<tr><td>Attendance ratio</td><td class="right">{{ number_format((float)($attendance['actual_attendance_ratio'] ?? $item->attendance_ratio ?? 1)*100,2) }}%</td></tr>
<tr><td>Salary proration applied</td><td class="right">{{ !empty($attendance['proration_applied']) ? 'Yes' : 'No' }}</td></tr>
@if(!empty($attendance['no_attendance_data_fallback']))<tr><td colspan="2" class="muted">No attendance rows were recorded for this employee in this month; full salary was retained.</td></tr>@endif
</table>

<h2>Deductions</h2>
<table>
<tr><th>Description</th><th class="right">Amount</th></tr>
<tr><td>Provident Fund ({{ $deductions['pf_rate'] ?? '—' }}%)</td><td class="right">₹{{ number_format((float)$item->pf_amount,2) }}</td></tr>
<tr><td>ESI ({{ $deductions['esi_rate'] ?? '—' }}%)</td><td class="right">₹{{ number_format((float)$item->esi_amount,2) }}</td></tr>
<tr><td>TDS</td><td class="right">₹{{ number_format((float)$item->tds_amount,2) }}</td></tr>
<tr><td>Other deductions</td><td class="right">₹{{ number_format((float)$item->other_deductions,2) }}</td></tr>
<tr class="total"><th>Total deductions</th><th class="right">₹{{ number_format((float)$item->pf_amount+(float)$item->esi_amount+(float)$item->tds_amount+(float)$item->other_deductions,2) }}</th></tr>
<tr class="total"><th>Net salary</th><th class="right">₹{{ number_format((float)$item->net_amount,2) }}</th></tr>
</table>
<p class="muted">This payslip reflects the approved payroll run and its saved attendance / deduction snapshot.</p>
</body>
</html>