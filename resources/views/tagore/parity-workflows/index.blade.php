@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') }}">
<style>
.pw{max-width:1440px;margin:auto;padding:20px}.pw-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.pw-card{background:var(--tg-surface,#fff);border:1px solid var(--tg-line,#e5e7eb);border-radius:14px;padding:16px;min-width:0}.pw-card h2{font-size:18px;margin:0 0 5px}.pw-card p{font-size:12px;color:var(--tg-muted);margin:0 0 12px}.pw-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.pw-field{display:flex;flex-direction:column;gap:4px;font-size:11px;color:var(--tg-muted)}.pw-field input,.pw-field select,.pw-field textarea{width:100%;min-width:0}.pw-wide{grid-column:1/-1}.pw-table{width:100%;border-collapse:collapse;font-size:11px}.pw-table th,.pw-table td{padding:8px;border-bottom:1px solid var(--tg-line,#e5e7eb);text-align:left;vertical-align:top}.pw-scroll{overflow:auto}.pw-lines{display:grid;gap:8px}.pw-line{display:grid;grid-template-columns:2fr 1fr 1fr;gap:7px}.pw-line label{font-size:10px;color:var(--tg-muted)}.pw-line input,.pw-line select{width:100%}.pw-actions{display:flex;gap:6px;flex-wrap:wrap}@media(max-width:760px){.pw{padding:10px}.pw-grid{grid-template-columns:1fr}.pw-form{grid-template-columns:1fr}.pw-table{min-width:580px}}
</style>
<div class="tg-app"><div class="pw">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group"><div><strong>Tagore ERP</strong><span>Integrated workflows</span></div></a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger"><strong>Action not completed:</strong> {{ $errors->first() }}</div>@endif
<section class="tg-hero"><span class="tg-eyebrow">Operational completion pack</span><h1>Finance & institutional workflows</h1><p>Double-entry accounting, fixed assets, mess inventory, timetable substitutions and library circulation controls.</p>@if($roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty())<a class="tg-btn primary" href="{{ route('tagore.parity-workflows.finance.statements') }}">Open financial statements</a>@endif</section>

@if($roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty())
<section class="pw-grid">
<div class="pw-card"><h2>Chart of accounts</h2><p>Institution-specific accounts with unique codes.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.finance.accounts.store') }}">@csrf
<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="pw-field">Code<input name="code" required maxlength="32"></label><label class="pw-field">Name<input name="name" required maxlength="160"></label>
<label class="pw-field">Type<select name="account_type">@foreach(['asset','liability','equity','income','expense'] as $v)<option value="{{ $v }}">{{ ucfirst($v) }}</option>@endforeach</select></label>
<label class="pw-field">Normal balance<select name="normal_balance"><option value="debit">Debit</option><option value="credit">Credit</option></select></label><label class="pw-field">Cash-flow activity<select name="cash_flow_activity"><option value="">Unclassified</option><option value="operating">Operating</option><option value="investing">Investing</option><option value="financing">Financing</option></select></label><label class="pw-field">Opening balance<input type="number" name="opening_balance" min="0" step=".01" value="0" required></label>
<label class="pw-field pw-wide">Parent account<select name="parent_id"><option value="">None</option>@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->institution_id }} · {{ $a->code }} — {{ $a->name }}</option>@endforeach</select></label>
<div class="pw-wide"><button class="tg-btn primary">Add account</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Institution</th><th>Code</th><th>Account</th><th>Type</th><th>Cash-flow activity</th></tr></thead><tbody>@forelse($accounts as $a)<tr><td>{{ $a->institution_id }}</td><td>{{ $a->code }}</td><td>{{ $a->name }}</td><td>{{ ucfirst($a->account_type) }}</td><td>{{ $a->cash_flow_activity ? ucfirst($a->cash_flow_activity) : 'Unclassified' }}</td></tr>@empty<tr><td colspan="5">No accounts yet.</td></tr>@endforelse</tbody></table></div>
<h3>Trial balance · posted entries only</h3><div class="pw-scroll"><table class="pw-table"><thead><tr><th>Account</th><th>Debit</th><th>Credit</th><th>Net movement</th></tr></thead><tbody>@forelse($ledgerBalances as $balance)<tr><td>{{ $balance->institution_id }} · {{ $balance->code }} — {{ $balance->name }}</td><td>₹{{ number_format($balance->debit_total,2) }}</td><td>₹{{ number_format($balance->credit_total,2) }}</td><td>₹{{ number_format((float)$balance->debit_total-(float)$balance->credit_total,2) }}</td></tr>@empty<tr><td colspan="4">No posted ledger balances.</td></tr>@endforelse</tbody></table></div>
<h3>Account-type balance summary · opening + posted movements</h3><div class="pw-scroll"><table class="pw-table"><tbody><tr><th>Assets</th><td>₹{{ number_format($statementSummary['asset'],2) }}</td><th>Liabilities</th><td>₹{{ number_format($statementSummary['liability'],2) }}</td></tr><tr><th>Equity</th><td>₹{{ number_format($statementSummary['equity'],2) }}</td><th>Income</th><td>₹{{ number_format($statementSummary['income'],2) }}</td></tr><tr><th>Expenses</th><td>₹{{ number_format($statementSummary['expense'],2) }}</td><th>Net result</th><td>₹{{ number_format($statementSummary['income']-$statementSummary['expense'],2) }}</td></tr></tbody></table></div>
</div>
<div class="pw-card"><h2>Balanced journal</h2><p>Debits and credits must balance. Posted entries are immutable and corrections use reversals.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.finance.journals.store') }}">@csrf
<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Date<input type="date" name="entry_date" value="{{ today()->toDateString() }}" required></label>
<label class="pw-field">Voucher type<select name="voucher_type">@foreach(['journal','receipt','payment','contra','adjustment'] as $v)<option value="{{ $v }}">{{ ucfirst($v) }}</option>@endforeach</select></label><label class="pw-field">Narration<input name="narration" maxlength="500" required></label>
<div class="pw-wide pw-lines" id="pw-lines">@for($n=0;$n<2;$n++)<div class="pw-line"><label>Account<select name="lines[{{ $n }}][account_id]" required><option value="">Choose</option>@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->institution_id }} · {{ $a->code }} — {{ $a->name }}</option>@endforeach</select></label><label>Debit<input type="number" name="lines[{{ $n }}][debit]" min="0" step=".01" value="0" required></label><label>Credit<input type="number" name="lines[{{ $n }}][credit]" min="0" step=".01" value="0" required></label></div>@endfor</div>
<div class="pw-wide pw-actions"><button class="tg-btn" type="button" id="pw-add-line">Add line</button><button class="tg-btn primary">Save draft</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Voucher</th><th>Date</th><th>Narration</th><th>Status</th><th>Actions</th></tr></thead><tbody>@forelse($journals as $j)<tr><td>{{ $j->voucher_no }}</td><td>{{ $j->entry_date }}</td><td>{{ $j->narration }}</td><td>{{ strtoupper($j->status) }}</td><td><div class="pw-actions">@if($j->status==='draft')<form method="POST" action="{{ route('tagore.parity-workflows.finance.journals.post',$j->id) }}">@csrf @method('PATCH')<button class="tg-btn">Post</button></form>@elseif($j->status==='posted')<form method="POST" action="{{ route('tagore.parity-workflows.finance.journals.reverse',$j->id) }}">@csrf<button class="tg-btn">Reverse</button></form>@endif</div></td></tr>@empty<tr><td colspan="5">No journals yet.</td></tr>@endforelse</tbody></table></div>
<h3>Bank statement reconciliation</h3><p>Enter statement lines from the bank's perspective (bank credit = ledger debit; bank debit = ledger credit), then match the exact amount to a posted journal line.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.finance.bank-lines.store') }}">@csrf
<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="pw-field">Bank ledger account<select name="account_id">@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->institution_id }} · {{ $a->code }} — {{ $a->name }}</option>@endforeach</select></label>
<label class="pw-field">Statement reference<input name="bank_reference" maxlength="160"></label><label class="pw-field">Transaction date<input type="date" name="transaction_date" value="{{ today()->toDateString() }}" required></label>
<label class="pw-field">Amount<input type="number" name="amount" min=".01" step=".01" required></label><label class="pw-field">Direction<select name="direction"><option value="debit">Debit</option><option value="credit">Credit</option></select></label>
<label class="pw-field pw-wide">Description<input name="description" maxlength="500"></label><div class="pw-wide"><button class="tg-btn">Add statement line</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Date</th><th>Account</th><th>Reference</th><th>Amount</th><th>Status / match</th></tr></thead><tbody>
@forelse($bankLines as $b)<tr><td>{{ $b->transaction_date }}</td><td>{{ $b->account_code }} · {{ $b->account_name }}</td><td>{{ $b->bank_reference }}</td><td>{{ strtoupper($b->direction) }} ₹{{ number_format($b->amount,2) }}</td><td>@if($b->status==='matched')Matched to journal #{{ $b->matched_journal_id }}@else<form method="POST" action="{{ route('tagore.parity-workflows.finance.bank-lines.match',$b->id) }}">@csrf @method('PATCH')<select name="journal_line_id" required><option value="">Select posted ledger line</option>@foreach($journalLines->where('institution_id',$b->institution_id)->where('account_id',$b->account_id) as $line)<option value="{{ $line->id }}">{{ $line->voucher_no }} · {{ $line->entry_date }} · Dr {{ number_format($line->debit,2) }} / Cr {{ number_format($line->credit,2) }}</option>@endforeach</select><button class="tg-btn">Match</button></form>@endif</td></tr>@empty<tr><td colspan="5">No bank statement lines.</td></tr>@endforelse
</tbody></table></div>
<h3>Budget control and variance</h3><p>Budgets are drafts until an independent finance user approves them. Actuals are calculated from posted ledger movements in the selected period.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.finance.budgets.store') }}">@csrf
<label class="pw-field">Institution<select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="pw-field">Ledger account<select name="account_id" required>@foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->institution_id }} · {{ $a->code }} — {{ $a->name }}</option>@endforeach</select></label>
<label class="pw-field">Fiscal year<input name="fiscal_year" maxlength="9" placeholder="2026-27" required></label>
<label class="pw-field">Budget amount<input type="number" name="budget_amount" min=".01" step=".01" required></label>
<label class="pw-field">Period start<input type="date" name="period_start" required></label>
<label class="pw-field">Period end<input type="date" name="period_end" required></label>
<label class="pw-field pw-wide">Notes<input name="notes" maxlength="500"></label><div class="pw-wide"><button class="tg-btn primary">Save budget draft</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Account</th><th>Period</th><th>Budget</th><th>Actual</th><th>Variance</th><th>Status / approval</th></tr></thead><tbody>
@forelse($budgets as $b)<tr><td>{{ $b->institution_id }} · {{ $b->account_code }} — {{ $b->account_name }}</td><td>{{ $b->fiscal_year }}<br>{{ $b->period_start }}–{{ $b->period_end }}</td><td>₹{{ number_format($b->budget_amount,2) }}</td><td>₹{{ number_format($b->actual_amount,2) }}</td><td>₹{{ number_format($b->variance,2) }}</td><td>{{ strtoupper($b->status) }} @if($b->status==='draft' && (int)$b->created_by!==$currentUserId)<form method="POST" action="{{ route('tagore.parity-workflows.finance.budgets.decision',$b->id) }}">@csrf @method('PATCH')<input type="hidden" name="decision" value="approved"><input name="approval_note" maxlength="500" placeholder="Approval note"><button class="tg-btn">Approve</button></form><form method="POST" action="{{ route('tagore.parity-workflows.finance.budgets.decision',$b->id) }}">@csrf @method('PATCH')<input type="hidden" name="decision" value="rejected"><input name="approval_note" maxlength="500" placeholder="Rejection reason"><button class="tg-btn">Reject</button></form>@elseif($b->status==='draft')Awaiting independent review @elseif($b->approval_note)<small>{{ $b->approval_note }}</small>@endif</td></tr>@empty<tr><td colspan="6">No budgets configured.</td></tr>@endforelse
</tbody></table></div>
<h3>Tally ledger export</h3><form class="pw-form" method="GET" action="{{ route('tagore.parity-workflows.finance.tally-export') }}">
<label class="pw-field">Institution<select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="pw-field">From<input type="date" name="from" value="{{ today()->startOfYear()->toDateString() }}" required></label>
<label class="pw-field">To<input type="date" name="to" value="{{ today()->toDateString() }}" required></label><div><button class="tg-btn">Download posted ledger CSV</button></div></form>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.finance.periods.store') }}">@csrf
<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Starts<input type="date" name="starts_on" required></label><label class="pw-field">Ends<input type="date" name="ends_on" required></label><div><button class="tg-btn">Open period</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Institution</th><th>Period</th><th>Status</th><th></th></tr></thead><tbody>@forelse($periods as $p)<tr><td>{{ $p->institution_id }}</td><td>{{ $p->starts_on }}–{{ $p->ends_on }}</td><td>{{ strtoupper($p->status) }}</td><td>@if($p->status==='open')<form method="POST" action="{{ route('tagore.parity-workflows.finance.periods.close',$p->id) }}">@csrf @method('PATCH')<button class="tg-btn">Close</button></form>@endif</td></tr>@empty<tr><td colspan="4">No periods.</td></tr>@endforelse</tbody></table></div>
</div>
</section>
@endif

@if($roles->intersect(['OWNER','ACCOUNTS','PRINCIPAL'])->isNotEmpty())
<section class="pw-grid pw-section">
<div class="pw-card"><h2>Fixed assets</h2><p>Assignment, serial number, straight-line depreciation and lifecycle history.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.assets.configure-depreciation') }}">@csrf
<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Asset<select name="asset_id">@foreach($assets as $a)<option value="{{ $a->id }}">{{ $a->asset_tag }} — {{ $a->name }}</option>@endforeach</select></label>
<label class="pw-field">Serial no<input name="serial_no" maxlength="120"></label><label class="pw-field">Useful life (months)<input type="number" name="useful_life_months" min="1" max="1200" required></label><label class="pw-field">Salvage value<input type="number" name="salvage_value" min="0" step=".01" value="0" required></label><label class="pw-field">Method<select name="depreciation_method"><option value="straight_line">Straight line</option></select></label>
<label class="pw-field">Depreciation expense account<select name="depreciation_expense_account_id" required><option value="">Choose expense account</option>@foreach($accounts->where('account_type','expense')->where('normal_balance','debit') as $a)<option value="{{ $a->id }}">{{ $a->institution_id }} · {{ $a->code }} — {{ $a->name }}</option>@endforeach</select></label>
<label class="pw-field">Accumulated depreciation account<select name="accumulated_depreciation_account_id" required><option value="">Choose contra-asset account</option>@foreach($accounts->where('account_type','asset')->where('normal_balance','credit') as $a)<option value="{{ $a->id }}">{{ $a->institution_id }} · {{ $a->code }} — {{ $a->name }}</option>@endforeach</select></label>
<div class="pw-wide"><button class="tg-btn primary">Save policy & ledger mapping</button></div></form>
<form class="pw-form pw-section" method="POST" action="{{ route('tagore.parity-workflows.assets.assign') }}">@csrf<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Asset<select name="asset_id">@foreach($assets as $a)<option value="{{ $a->id }}">{{ $a->asset_tag }} — {{ $a->name }}</option>@endforeach</select></label><label class="pw-field">Custodian<select name="assigned_to"><option value="">Unassigned</option>@foreach($staff as $u)<option value="{{ $u->id }}">{{ $u->name }} #{{ $u->id }}</option>@endforeach</select></label><label class="pw-field">Department<input name="department"></label><div class="pw-wide"><button class="tg-btn">Record assignment</button></div></form>
<form class="pw-form pw-section" method="POST" action="{{ route('tagore.parity-workflows.assets.depreciate') }}">@csrf<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Through date<input type="date" name="through_date" value="{{ today()->toDateString() }}" required></label><div><button class="tg-btn">Run depreciation</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Asset</th><th>Cost</th><th>Accumulated</th><th>Life</th></tr></thead><tbody>@forelse($assets as $a)<tr><td>{{ $a->asset_tag }} · {{ $a->name }}</td><td>₹{{ number_format($a->cost,2) }}</td><td>₹{{ number_format($a->accumulated_depreciation,2) }}</td><td>{{ $a->useful_life_months ?: 'Not set' }}</td></tr>@empty<tr><td colspan="4">No active assets.</td></tr>@endforelse</tbody></table></div>
</div>
<div class="pw-card"><h2>Maintenance & disposal</h2><p>Disposal requires independent approval.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.assets.maintenance') }}">@csrf<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Asset<select name="asset_id">@foreach($assets as $a)<option value="{{ $a->id }}">{{ $a->asset_tag }} — {{ $a->name }}</option>@endforeach</select></label><label class="pw-field pw-wide">Description<input name="description" required maxlength="500"></label><label class="pw-field">Cost<input type="number" name="cost" min="0" step=".01" value="0" required></label><label class="pw-field">Service date<input type="date" name="service_date" value="{{ today()->toDateString() }}" required></label><div class="pw-wide"><button class="tg-btn">Add maintenance</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Asset</th><th>Service</th><th>Cost</th><th>Status / approval</th></tr></thead><tbody>@forelse($maintenance as $m)<tr><td>{{ $m->asset_id }}</td><td>{{ $m->service_date }} · {{ $m->description }}</td><td>₹{{ number_format($m->cost,2) }}</td><td>{{ strtoupper($m->status) }} @if($m->status==='open' && $roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty())<div class="pw-actions">@foreach(['approved','rejected'] as $decision)<form method="POST" action="{{ route('tagore.parity-workflows.assets.maintenance.decision',$m->id) }}">@csrf @method('PATCH')<input type="hidden" name="decision" value="{{ $decision }}"><button class="tg-btn">{{ ucfirst($decision) }}</button></form>@endforeach</div>@endif</td></tr>@empty<tr><td colspan="4">No maintenance records.</td></tr>@endforelse</tbody></table></div>
<form class="pw-form pw-section" method="POST" action="{{ route('tagore.parity-workflows.assets.disposals.store') }}">@csrf<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Asset<select name="asset_id">@foreach($assets as $a)<option value="{{ $a->id }}">{{ $a->asset_tag }} — {{ $a->name }}</option>@endforeach</select></label><label class="pw-field pw-wide">Reason<textarea name="reason" required></textarea></label><label class="pw-field">Sale amount<input type="number" name="sale_amount" min="0" step=".01" value="0" required></label><div><button class="tg-btn">Request disposal</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Asset</th><th>Reason</th><th>Decision</th></tr></thead><tbody>@forelse($disposals as $d)<tr><td>{{ $d->asset_id }}</td><td>{{ $d->reason }}</td><td><div class="pw-actions">@foreach(['approved','rejected'] as $decision)<form method="POST" action="{{ route('tagore.parity-workflows.assets.disposals.decision',$d->id) }}">@csrf @method('PATCH')<input type="hidden" name="decision" value="{{ $decision }}"><button class="tg-btn">{{ ucfirst($decision) }}</button></form>@endforeach</div></td></tr>@empty<tr><td colspan="3">No pending disposals.</td></tr>@endforelse</tbody></table></div>
</div></section>
@endif

@if($roles->intersect(['OWNER','PRINCIPAL','ACCOUNTS','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE'])->isNotEmpty())
<section class="pw-grid pw-section">
<div class="pw-card"><h2>Hostel mess stock</h2><p>Record receipts, consumption, wastage and positive stock adjustments.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.mess.items.store') }}">@csrf<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Item<input name="name" required></label><label class="pw-field">Unit<input name="unit" value="kg" required></label><label class="pw-field">Reorder level<input type="number" name="reorder_level" min="0" step=".001" value="0" required></label><label class="pw-field">Unit cost<input type="number" name="unit_cost" min="0" step=".01" value="0" required></label><div><button class="tg-btn primary">Add stock item</button></div></form>
<form class="pw-form pw-section" method="POST" action="{{ route('tagore.parity-workflows.mess.movements.store') }}">@csrf<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Item<select name="stock_item_id">@foreach($stock as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $s->quantity }} {{ $s->unit }})</option>@endforeach</select></label><label class="pw-field">Movement<select name="movement_type"><option value="received">Received</option><option value="consumed">Consumed</option><option value="wastage">Wastage</option><option value="adjustment">Positive adjustment</option></select></label><label class="pw-field">Quantity<input type="number" name="quantity" min=".001" step=".001" required></label><label class="pw-field">Unit cost<input type="number" name="unit_cost" min="0" step=".01"></label><label class="pw-field">Reference<input name="reference" maxlength="120"></label><label class="pw-field pw-wide">Notes<textarea name="notes"></textarea></label><div><button class="tg-btn">Record movement</button></div></form>
</div>
<div class="pw-card"><h2>Mess stock ledger</h2><div class="pw-scroll"><table class="pw-table"><thead><tr><th>Item</th><th>Balance</th><th>Reorder</th><th>Unit cost</th></tr></thead><tbody>@forelse($stock as $s)<tr><td>{{ $s->name }}</td><td>{{ number_format($s->quantity,3) }} {{ $s->unit }}</td><td>{{ number_format($s->reorder_level,3) }}</td><td>₹{{ number_format($s->unit_cost,2) }}</td></tr>@empty<tr><td colspan="4">No stock items.</td></tr>@endforelse</tbody></table></div><h3>Recent movements</h3><div class="pw-scroll"><table class="pw-table"><thead><tr><th>Date</th><th>Item</th><th>Type</th><th>Qty</th></tr></thead><tbody>@forelse($stockMovements as $m)<tr><td>{{ $m->created_at }}</td><td>{{ $m->stock_item_id }}</td><td>{{ strtoupper($m->movement_type) }}</td><td>{{ number_format($m->quantity,3) }}</td></tr>@empty<tr><td colspan="4">No movements.</td></tr>@endforelse</tbody></table></div></div>
</section>
@endif

@if($roles->intersect(['OWNER','PRINCIPAL','ACCOUNTS','HOSTEL_SUPERINTENDENT','MESS_INCHARGE'])->isNotEmpty())
<section class="pw-grid pw-section">
<div class="pw-card"><h2>Mess procurement</h2><p>Create supplier purchase orders from the institution vendor register. Orders remain drafts until independently approved.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.mess.purchase-orders.store') }}">@csrf
<label class="pw-field">Institution<select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
<label class="pw-field">Supplier<select name="vendor_id" required><option value="">Choose supplier</option>@foreach($messVendors as $v)<option value="{{ $v->id }}">{{ $v->institution_id }} · {{ $v->name }}</option>@endforeach</select></label>
<label class="pw-field pw-wide">Order lines JSON<textarea name="items_json" rows="4" required placeholder='[{"stock_item_id":1,"quantity":50,"unit_cost":35.00}]'></textarea><small>Use active mess stock item IDs. Quantity and unit cost are required for each line.</small></label>
<label class="pw-field pw-wide">Notes<input name="notes" maxlength="2000"></label>
<div class="pw-wide"><button class="tg-btn primary">Save mess purchase order</button></div></form>
</div>
<div class="pw-card"><h2>Mess purchase orders & goods receipts</h2>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>PO / Supplier</th><th>Value</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($messPurchaseOrders as $po)
<tr><td>{{ $po->po_no }}<br><small>{{ $po->vendor_name }} · {{ $po->order_date }}</small></td><td>₹{{ number_format($po->total_amount,2) }}</td><td>{{ strtoupper($po->status) }}</td><td>
@if($po->status==='draft' && (int)$po->created_by!==$currentUserId)
<form method="POST" action="{{ route('tagore.parity-workflows.mess.purchase-orders.approve',$po->id) }}">@csrf @method('PATCH')<button class="tg-btn primary">Approve</button></form>
@elseif($po->status==='draft')<small>Awaiting independent approval</small>
@elseif(in_array($po->status,['approved','partial']))
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.mess.purchase-orders.receive',$po->id) }}">@csrf @method('PATCH')
<label class="pw-field">Supplier challan / receipt ref<input name="client_reference" maxlength="100" required></label>
<label class="pw-field">Receipt notes<input name="notes" maxlength="2000"></label>
<label class="pw-field pw-wide">Received lines JSON<textarea name="lines_json" rows="3" required>{{ json_encode($messPurchaseOrderLines->where('purchase_order_id',$po->id)->map(fn($line)=>['purchase_order_item_id'=>(int)$line->id,'received_quantity'=>max(0,(float)$line->ordered_quantity-(float)$line->received_quantity),'unit_cost'=>(float)$line->unit_cost])->filter(fn($line)=>$line['received_quantity']>0)->values()->all()) }}</textarea></label>
<button class="tg-btn">Post receipt</button></form>
@else<small>Fully received</small>@endif
</td></tr>
@empty<tr><td colspan="4">No mess purchase orders.</td></tr>@endforelse
</tbody></table></div>
<h3>Recent mess GRNs</h3><div class="pw-scroll"><table class="pw-table"><thead><tr><th>GRN</th><th>PO</th><th>Supplier reference</th><th>Received at</th><th>Total</th></tr></thead><tbody>
@forelse($messGoodsReceipts as $grn)<tr><td>{{ $grn->grn_no }}</td><td>#{{ $grn->purchase_order_id }}</td><td>{{ $grn->client_reference }}</td><td>{{ $grn->received_at }}</td><td>₹{{ number_format($grn->total_amount,2) }}</td></tr>@empty<tr><td colspan="5">No mess goods receipts.</td></tr>@endforelse
</tbody></table></div></div>
</section>
@endif

@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR'])->isNotEmpty())
<section class="pw-grid pw-section">
<div class="pw-card"><h2>Timetable builder</h2><p>Rejects teacher/room overlap and duplicate class periods.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.timetable.slots.store') }}">@csrf
<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Academic year ID<input type="number" name="academic_year_id" min="1" required></label>
<label class="pw-field">Class/section<select name="standard_link_id">@foreach($classes as $c)<option value="{{ $c->id }}">School {{ $c->school_id }} · {{ $c->standard_id }}/{{ $c->section_id }}</option>@endforeach</select></label><label class="pw-field">Teacher<select name="teacher_id">@foreach($staff as $u)<option value="{{ $u->id }}">{{ $u->name }} #{{ $u->id }}</option>@endforeach</select></label>
<label class="pw-field">Subject ID<input type="number" name="subject_id" min="1"></label><label class="pw-field">Room<input name="room"></label><label class="pw-field">Day<select name="day_of_week">@foreach([1=>'Monday',2=>'Tuesday',3=>'Wednesday',4=>'Thursday',5=>'Friday',6=>'Saturday',7=>'Sunday'] as $n=>$day)<option value="{{ $n }}">{{ $day }}</option>@endforeach</select></label><label class="pw-field">Period<input type="number" name="period_no" min="1" max="16" required></label><label class="pw-field">Starts<input type="time" name="starts_at" required></label><label class="pw-field">Ends<input type="time" name="ends_at" required></label><div class="pw-wide"><button class="tg-btn primary">Save slot</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Class</th><th>Teacher</th><th>Day/period</th><th>Time</th><th>Room</th></tr></thead><tbody>@forelse($slots as $s)<tr><td>{{ $s->standard_link_id }}</td><td>{{ $s->teacher_id }}</td><td>{{ $s->day_of_week }}/{{ $s->period_no }}</td><td>{{ $s->starts_at }}–{{ $s->ends_at }}</td><td>{{ $s->room }}</td></tr>@empty<tr><td colspan="5">No slots yet.</td></tr>@endforelse</tbody></table></div></div>
<div class="pw-card"><h2>Teacher substitution</h2><p>Find available teachers automatically. Suggestions exclude timetable clashes, approved leave and existing substitutions; Principal/Owner approval remains required.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.timetable.substitutions.store') }}" data-substitution-form data-suggestions-url="{{ route('tagore.parity-workflows.timetable.substitutions.suggestions') }}">@csrf
<label class="pw-field">Slot<select name="slot_id" data-substitution-slot required>@foreach($slots as $s)<option value="{{ $s->id }}">#{{ $s->id }} · {{ $s->starts_at }}–{{ $s->ends_at }}</option>@endforeach</select></label>
<label class="pw-field">Substitute<select name="substitute_teacher_id" data-substitution-teacher required><option value="">Choose a teacher or find suggestions</option>@foreach($staff as $u)<option value="{{ $u->id }}">{{ $u->name }} #{{ $u->id }}</option>@endforeach</select></label>
<label class="pw-field">Date<input type="date" name="substitution_date" data-substitution-date min="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required></label>
<label class="pw-field">Reason<input name="reason" required maxlength="500"></label>
<div class="pw-wide" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><button class="tg-btn" type="button" data-substitution-suggest>Find available teachers</button><span class="pw-muted" data-substitution-status role="status" aria-live="polite">Suggestions are ranked by subject experience and lighter timetable load.</span><button class="tg-btn primary" type="submit">Request substitution</button></div>
</form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Date</th><th>Original</th><th>Substitute</th><th>Status</th><th>Decision</th></tr></thead><tbody>@forelse($substitutions as $s)<tr><td>{{ $s->substitution_date }}</td><td>{{ $s->original_teacher_name }}</td><td>{{ $s->substitute_teacher_name }}</td><td>{{ strtoupper($s->status) }}</td><td>@if($s->status==='pending' && $roles->intersect(['OWNER','PRINCIPAL'])->isNotEmpty())@foreach(['approved','rejected'] as $decision)<form method="POST" action="{{ route('tagore.parity-workflows.timetable.substitutions.decision',$s->id) }}">@csrf @method('PATCH')<input type="hidden" name="decision" value="{{ $decision }}"><button class="tg-btn">{{ ucfirst($decision) }}</button></form>@endforeach @endif</td></tr>@empty<tr><td colspan="5">No requests.</td></tr>@endforelse</tbody></table></div></div>
</section>
@endif

@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER','LIBRARIAN','STUDENT','PARENT'])->isNotEmpty())
<section class="pw-grid pw-section">
<div class="pw-card"><h2>Library reservations</h2><p>Uses the existing legacy catalogue and school identity mapping.</p>
<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.library.reservations.store') }}">@csrf<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Book<select name="book_id">@foreach($books as $b)<option value="{{ $b->id }}">{{ $b->title }} · {{ $b->book_code }}</option>@endforeach</select></label><label class="pw-field">Borrower<select name="user_id"><option value="">My account</option>@foreach($staff as $u)<option value="{{ $u->id }}">{{ $u->name }} #{{ $u->id }}</option>@endforeach</select></label><label class="pw-field">Hold until<input type="date" name="reserved_until" min="{{ today()->toDateString() }}"></label><div><button class="tg-btn primary">Queue reservation</button></div></form>
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Book</th><th>Borrower</th><th>Until</th><th>Status</th></tr></thead><tbody>@forelse($reservations as $r)<tr><td>{{ $r->book_title }}</td><td>{{ $r->borrower_name }}</td><td>{{ $r->reserved_until ?: '—' }}</td><td>{{ strtoupper($r->status) }}</td></tr>@empty<tr><td colspan="4">No reservations.</td></tr>@endforelse</tbody></table></div></div>
<div class="pw-card"><h2>Library fines</h2><p>Manually assess after checking the returned lending record; payments support partial settlement.</p>
@if($roles->intersect(['OWNER','PRINCIPAL','LIBRARIAN'])->isNotEmpty())<form class="pw-form" method="POST" action="{{ route('tagore.parity-workflows.library.fines.store') }}">@csrf<label class="pw-field">Institution<select name="institution_id">@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label><label class="pw-field">Lending ID<input type="number" name="lending_id" min="1" required></label><label class="pw-field">Fine amount<input type="number" name="amount" min=".01" step=".01" required></label><div><button class="tg-btn">Assess fine</button></div></form>@endif
<div class="pw-scroll"><table class="pw-table"><thead><tr><th>Borrower</th><th>Fine</th><th>Paid</th><th>Status</th><th>Payment</th></tr></thead><tbody>@forelse($fines as $f)<tr><td>{{ $f->borrower_name }}</td><td>₹{{ number_format($f->amount,2) }}</td><td>₹{{ number_format($f->paid_amount,2) }}</td><td>{{ strtoupper($f->status) }}</td><td>@if($f->status!=='paid' && $roles->intersect(['OWNER','ACCOUNTS','CASHIER'])->isNotEmpty())<form method="POST" action="{{ route('tagore.parity-workflows.library.fines.pay',$f->id) }}">@csrf<input type="number" name="amount" min=".01" max="{{ $f->amount-$f->paid_amount }}" step=".01" required><select name="payment_method" required><option value="cash">Cash</option><option value="upi">UPI</option><option value="bank">Bank</option><option value="card">Card</option><option value="cheque">Cheque</option></select><input type="text" name="reference" maxlength="100" placeholder="Reference"><button class="tg-btn">Record</button></form>@endif</td></tr>@empty<tr><td colspan="5">No fines.</td></tr>@endforelse</tbody></table></div></div>
</section>
@endif
</div></div>
<script>
(function(){const host=document.getElementById('pw-lines'),add=document.getElementById('pw-add-line');if(!host||!add)return;add.addEventListener('click',function(){const index=host.querySelectorAll('.pw-line').length;if(index>=10){add.disabled=true;return;}const row=host.querySelector('.pw-line').cloneNode(true);row.querySelectorAll('select,input').forEach(function(f){f.name=f.name.replace(/lines\[\d+\]/,'lines['+index+']');if(f.tagName==='SELECT')f.selectedIndex=0;else f.value='0';});host.appendChild(row);});})();
</script>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-substitution-form]');
    if (!form) return;
    const button = form.querySelector('[data-substitution-suggest]');
    const slot = form.querySelector('[data-substitution-slot]');
    const date = form.querySelector('[data-substitution-date]');
    const teacher = form.querySelector('[data-substitution-teacher]');
    const status = form.querySelector('[data-substitution-status]');
    button.addEventListener('click', async () => {
        if (!slot.value || !date.value) {
            status.textContent = 'Choose a timetable slot and date first.';
            return;
        }
        button.disabled = true;
        status.textContent = 'Checking timetable, leave and substitution conflicts…';
        try {
            const params = new URLSearchParams({ slot_id: slot.value, substitution_date: date.value });
            const response = await fetch(form.dataset.suggestionsUrl + '?' + params.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || 'Could not calculate available substitutes.');
            teacher.replaceChildren(new Option('Choose an available teacher', ''));
            payload.suggestions.forEach((candidate) => {
                const reason = candidate.reason + ' · ' + candidate.weekly_load + ' scheduled periods';
                teacher.add(new Option(candidate.name + ' · ' + reason, String(candidate.id)));
            });
            if (payload.suggestions.length) {
                teacher.value = String(payload.suggestions[0].id);
                status.textContent = payload.suggestions.length + ' available teacher(s) found. Best fit selected; you can change it before requesting approval.';
            } else {
                status.textContent = 'No available teacher found for this slot and date.';
            }
        } catch (error) {
            status.textContent = error.message || 'Suggestion lookup failed.';
        } finally {
            button.disabled = false;
        }
    });
});
</script>

@endsection
