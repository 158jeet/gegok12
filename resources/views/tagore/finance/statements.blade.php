@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261209-financial-statements-mobile1' }}">
<style>
.tg-app,.tg-shell{min-width:0;max-width:100%;overflow-x:clip}
.tg-grid,.tg-grid>*,.tg-card,.tg-table-wrap{min-width:0;max-width:100%}
.tg-table-wrap{width:100%;overflow-x:auto;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch}
.tg-table-wrap>table{min-width:720px;max-width:none}
@media(max-width:760px){.tg-app .tg-grid{grid-template-columns:minmax(0,1fr)!important}.tg-app .tg-grid>div{min-width:0;width:100%}}
</style>
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Financial statements</span></div></div><a class="tg-btn" href="{{ route('tagore.parity-workflows.index') }}">Finance workflows</a></header>
<section class="tg-hero"><div><span class="tg-eyebrow">Posted-ledger reporting</span><h1>Financial statements</h1><p>{{ $institution->display_name }} · {{ \Carbon\Carbon::parse($from)->format('d M Y') }} to {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</p></div></section>
<section class="tg-card"><form method="GET" action="{{ route('tagore.parity-workflows.finance.statements') }}" class="tg-form"><div class="tg-grid">
<label class="tg-field"><span>Institution</span><select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}" @selected((int)$i->id === (int)$institutionId)>{{ $i->display_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>From</span><input type="date" name="from" value="{{ $from }}" required></label>
<label class="tg-field"><span>To</span><input type="date" name="to" value="{{ $to }}" required></label>
</div><button class="tg-btn primary" type="submit">Generate statements</button></form></section>
<section class="tg-grid">
<div class="tg-card"><span class="tg-eyebrow">Income</span><h2>₹{{ number_format($incomeTotal,2) }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Expenses</span><h2>₹{{ number_format($expenseTotal,2) }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Net surplus / deficit</span><h2>₹{{ number_format($netSurplus,2) }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Total assets</span><h2>₹{{ number_format($assetTotal,2) }}</h2></div>
</section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Income & expenditure statement</h2><p>Only posted journals dated inside the selected reporting period are included.</p></div></div>
<div class="tg-grid">
<div><h3>Income</h3><div class="tg-table-wrap"><table><thead><tr><th>Code</th><th>Account</th><th>Amount</th></tr></thead><tbody>
@forelse($incomeRows as $row)<tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>₹{{ number_format($row->period_amount,2) }}</td></tr>@empty<tr><td colspan="3">No posted income entries.</td></tr>@endforelse
<tr><th colspan="2">Total income</th><th>₹{{ number_format($incomeTotal,2) }}</th></tr></tbody></table></div></div>
<div><h3>Expenditure</h3><div class="tg-table-wrap"><table><thead><tr><th>Code</th><th>Account</th><th>Amount</th></tr></thead><tbody>
@forelse($expenseRows as $row)<tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>₹{{ number_format($row->period_amount,2) }}</td></tr>@empty<tr><td colspan="3">No posted expenditure entries.</td></tr>@endforelse
<tr><th colspan="2">Total expenditure</th><th>₹{{ number_format($expenseTotal,2) }}</th></tr></tbody></table></div></div>
</div></section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Balance sheet</h2><p>Closing balances include opening balances and all posted journals through {{ \Carbon\Carbon::parse($to)->format('d M Y') }}. Current-period surplus is included in equity below.</p></div>
@if(abs($balanceDifference) < 0.01)<span class="tg-status success">Balanced</span>@else<span class="tg-status warning">Difference ₹{{ number_format($balanceDifference,2) }}</span>@endif
</div>
<div class="tg-grid">
<div><h3>Assets</h3><div class="tg-table-wrap"><table><thead><tr><th>Code</th><th>Account</th><th>Closing</th></tr></thead><tbody>
@forelse($assetRows as $row)<tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>₹{{ number_format($row->closing_balance,2) }}</td></tr>@empty<tr><td colspan="3">No asset accounts.</td></tr>@endforelse
<tr><th colspan="2">Total assets</th><th>₹{{ number_format($assetTotal,2) }}</th></tr></tbody></table></div></div>
<div><h3>Liabilities & equity</h3><div class="tg-table-wrap"><table><thead><tr><th>Code</th><th>Account</th><th>Closing</th></tr></thead><tbody>
@foreach($liabilityRows as $row)<tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>₹{{ number_format($row->closing_balance,2) }}</td></tr>@endforeach
@foreach($equityRows as $row)<tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>₹{{ number_format($row->closing_balance,2) }}</td></tr>@endforeach
<tr><td>—</td><td>Current period surplus / deficit</td><td>₹{{ number_format($netSurplus,2) }}</td></tr>
<tr><th colspan="2">Total liabilities & equity</th><th>₹{{ number_format($liabilityTotal + $equityIncludingSurplus,2) }}</th></tr>
</tbody></table></div></div>
</div></section>
<section class="tg-grid">
<div class="tg-card"><h2>Trial balance control</h2><p>Debit and credit balances at the selected period end.</p><div class="tg-list"><div class="tg-list-item"><span>Debit balances</span><b>₹{{ number_format($trialDebit,2) }}</b></div><div class="tg-list-item"><span>Credit balances</span><b>₹{{ number_format($trialCredit,2) }}</b></div><div class="tg-list-item"><span>Difference</span><b>₹{{ number_format($trialDebit - $trialCredit,2) }}</b></div></div></div>
<div class="tg-card"><h2>Cash & bank movement</h2><p>Accounts identified as cash, bank or petty cash in the chart of accounts.</p><div class="tg-list"><div class="tg-list-item"><span>Opening</span><b>₹{{ number_format($cashOpening,2) }}</b></div><div class="tg-list-item"><span>Period movement</span><b>₹{{ number_format($cashMovement,2) }}</b></div><div class="tg-list-item"><span>Closing</span><b>₹{{ number_format($cashClosing,2) }}</b></div></div></div>
</section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Cash flow statement · direct method</h2><p>Posted cash/bank journal movements are classified using the explicit activity assigned to each counterpart ledger account.</p></div>@if($cashFlowComplete)<span class="tg-status success">Classified & reconciled</span>@else<span class="tg-status warning">Classification incomplete</span>@endif</div>
@if(!$cashFlowComplete)<p class="muted">Do not use this as a complete formal cash-flow statement yet. Assign every cash-impacting counterpart account to Operating, Investing or Financing. Unclassified movements and any reconciliation difference remain visible below.</p>@endif
<div class="tg-grid">
<div class="tg-card"><span class="tg-eyebrow">Operating activities</span><h2>₹{{ number_format($cashFlowRows['operating'],2) }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Investing activities</span><h2>₹{{ number_format($cashFlowRows['investing'],2) }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Financing activities</span><h2>₹{{ number_format($cashFlowRows['financing'],2) }}</h2></div>
<div class="tg-card"><span class="tg-eyebrow">Unclassified movement</span><h2>₹{{ number_format($cashFlowUnclassified,2) }}</h2></div>
</div>
<div class="tg-list"><div class="tg-list-item"><span>Net classified / unclassified movement</span><b>₹{{ number_format($cashFlowTotal,2) }}</b></div><div class="tg-list-item"><span>Cash & bank ledger movement</span><b>₹{{ number_format($cashMovement,2) }}</b></div><div class="tg-list-item"><span>Reconciliation difference</span><b>₹{{ number_format($cashFlowDifference,2) }}</b></div></div>
<h3>Cash-flow account mapping</h3><p>Classify counterpart accounts explicitly. Changes are audit-recorded and immediately update this statement.</p>
<div class="tg-table-wrap"><table><thead><tr><th>Code</th><th>Account</th><th>Type</th><th>Activity mapping</th></tr></thead><tbody>
@forelse($cashFlowAccounts as $account)<tr><td>{{ $account->code }}</td><td>{{ $account->name }}</td><td>{{ ucfirst($account->account_type) }}</td><td><form method="POST" action="{{ route('tagore.parity-workflows.finance.accounts.cash-flow-activity',$account->id) }}">@csrf @method('PATCH')<select name="cash_flow_activity"><option value="" @selected(!$account->cash_flow_activity)>Unclassified</option><option value="operating" @selected($account->cash_flow_activity==='operating')>Operating</option><option value="investing" @selected($account->cash_flow_activity==='investing')>Investing</option><option value="financing" @selected($account->cash_flow_activity==='financing')>Financing</option></select><button class="tg-btn">Save mapping</button></form></td></tr>@empty<tr><td colspan="4">No counterpart accounts are available for classification.</td></tr>@endforelse
</tbody></table></div></section>
<section class="tg-card"><h2>Cash & bank ledger detail</h2><div class="tg-table-wrap"><table><thead><tr><th>Code</th><th>Account</th><th>Opening</th><th>Period movement</th><th>Closing</th></tr></thead><tbody>
@forelse($cashRows as $row)<tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>₹{{ number_format($row->opening_balance_at_start,2) }}</td><td>₹{{ number_format($row->period_movement,2) }}</td><td>₹{{ number_format($row->closing_balance,2) }}</td></tr>@empty<tr><td colspan="5">No cash or bank accounts are identified. Name/code an asset account with “cash”, “bank” or “petty” for this movement summary.</td></tr>@endforelse
</tbody></table></div></section>
<p class="muted">This management statement is generated from the institution’s posted double-entry ledger. Draft journals and imported-but-unmatched bank lines are excluded. It is not a substitute for statutory review or a signed audit report.</p>
</div></div>
@endsection
