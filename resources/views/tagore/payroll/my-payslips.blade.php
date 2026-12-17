@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Employee self-service</span></div></div><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP home</a></header>
<section class="tg-hero"><div><span class="tg-eyebrow">My account</span><h1>My payslips</h1><p>Only approved and paid payroll runs are visible here.</p></div></section>
<section class="tg-card"><div class="tg-table-wrap"><table><thead><tr><th>Month</th><th>Institution</th><th>Gross</th><th>Deductions</th><th>Net salary</th><th>Attendance</th><th>Status</th><th>Download</th></tr></thead><tbody>
@forelse($items as $item)<tr><td>{{ $item->month }}</td><td>{{ $item->institution_name }}</td><td>₹{{ number_format($item->gross_amount,2) }}</td><td>₹{{ number_format($item->pf_amount+$item->esi_amount+$item->tds_amount+$item->other_deductions,2) }}</td><td>₹{{ number_format($item->net_amount,2) }}</td><td>{{ number_format($item->attendance_days,2) }} / {{ $item->working_days }}</td><td>{{ strtoupper($item->run_status) }}</td><td><a class="tg-btn primary" href="{{ route('tagore.payroll.my-payslip.download',$item->id) }}">Download PDF</a></td></tr>
@empty<tr><td colspan="8">No approved or paid payslips are available yet.</td></tr>@endforelse
</tbody></table></div></section>
</div></div>
@endsection