<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cashier Desk · Tagore ERP</title>
<link rel="icon" type="image/webp" href="{{ asset('uploads/tgi-logo.webp') }}">
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<style>
.cashier-filter{display:grid;grid-template-columns:repeat(4,minmax(0,1fr)) auto;gap:9px;align-items:end}
.cashier-filter label{display:grid;gap:5px;color:var(--tg-muted);font-size:12px}
.cashier-filter input,.cashier-filter select{width:100%;min-width:0}
.cashier-mode{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;border:1px solid var(--tg-line);border-radius:12px;background:var(--tg-card)}
.cashier-mode strong{font-variant-numeric:tabular-nums}
.cashier-table{min-width:760px;width:100%}
.cashier-table td{vertical-align:middle}
.tg-main{min-width:0;max-width:100%}
.tg-table-wrap{display:block;width:100%;max-width:100%;min-width:0;overflow-x:auto;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch}
.tg-table-wrap table{margin-bottom:0}
.cashier-filter{min-width:0;max-width:100%}
.cashier-filter input,.cashier-filter select{max-width:100%;box-sizing:border-box}
.cashier-collect{display:grid;grid-template-columns:100px 120px minmax(130px,1fr) auto;gap:6px;min-width:390px}
.cashier-collect input,.cashier-collect select{min-width:0;width:100%}
.cashier-muted{font-size:11px;color:var(--tg-muted)}
@media(max-width:900px){.cashier-filter{grid-template-columns:repeat(2,minmax(0,1fr))}.cashier-filter .cashier-submit{grid-column:1/-1}}
@media(max-width:900px){.tg-main{min-width:0;width:100%;max-width:100%}.tg-table-wrap{overflow-x:auto}.cashier-table{min-width:760px}}
@media(max-width:560px){.cashier-filter{grid-template-columns:1fr}.cashier-filter .cashier-submit{grid-column:auto}.cashier-collect{grid-template-columns:1fr 1fr;min-width:0}.cashier-collect .wide{grid-column:1/-1}.cashier-filter input,.cashier-filter select{width:100%;max-width:100%}}
</style>
</head>
<body class="tg-app">
<div class="tg-shell">
<header class="tg-topbar">
  <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions"><div><strong>Tagore ERP</strong><span>Cashier workspace</span></div></a>
  <div class="tg-top-actions"><div class="tg-user"><div class="tg-avatar">{{ strtoupper(substr(auth()->user()->name ?? 'T',0,1)) }}</div><span>{{ auth()->user()->name ?? 'User' }}</span></div><a class="tg-btn" href="{{ route('tagore.profile.edit') }}">My profile</a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">Dashboard</a><form method="POST" action="{{ route('logout') }}" style="margin:0">@csrf<button class="tg-btn" type="submit" aria-label="Log out of Tagore ERP">Logout</button></form></div>
</header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if(session('warning'))<div class="tg-alert" role="status">{{ session('warning') }}</div>@endif
@if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
<div class="tg-layout">
<aside class="tg-sidebar" aria-label="Cashier navigation">
  <div class="tg-side-label">Cashier workspace</div>
  <a class="tg-side-link active" href="{{ route('tagore.cashier.index') }}"><span class="tg-side-icon">⌂</span>Cashier desk</a>
  <a class="tg-side-link" href="{{ route('tagore.cashier.fees') }}"><span class="tg-side-icon">₹</span>Fee assignments</a>
  <a class="tg-side-link" href="{{ route('tagore.fees.accounts') }}"><span class="tg-side-icon">▤</span>Accounts & collections</a>
  <a class="tg-side-link" href="{{ route('tagore.fees.wallet') }}"><span class="tg-side-icon">◉</span>Fee wallets</a>
  <div class="tg-side-label">Your institution</div>
  @foreach($institutions as $institution)<span class="tg-side-link" style="cursor:default"><span class="tg-side-icon">▦</span>{{ $institution->display_name }}</span>@endforeach
</aside>
<main class="tg-main">
  <section class="tg-hero">
    <h1>Cashier desk</h1>
    <p>Daily collections, quick fee counter, family dues and receipts — limited to your assigned institution scope.</p>
    <div class="tg-hero-actions"><a class="tg-btn primary" href="#quick-collect">Collect a fee ↓</a><a class="tg-btn" href="#transactions">Find a receipt ↓</a></div>
  </section>
  @if($roles->contains('CASHIER'))
  <section class="tg-section" id="cashier-shift">
    <div class="tg-section-head"><div><h2>Cash drawer & shift control</h2><p>Counter collections require an open shift. Closing reconciles cash by denomination and non-cash receipts against terminal / bank statements; variances go to finance review.</p></div><span class="tg-status">{{ $activeShift ? 'Shift #' . $activeShift->id . ' open' : 'No open shift' }}</span></div>
    @if(!$activeShift)
      <form class="tg-card cashier-filter" method="POST" action="{{ route('tagore.cashier.shift.open') }}" style="padding:14px">
        @csrf
        <label>Institution<select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></label>
        <label>Opening cash float (₹)<input type="number" name="opening_float" min="0" max="10000000" step="0.01" value="0" required></label>
        <label style="grid-column:span 2">Opening note<input name="opening_note" maxlength="1000" placeholder="Counter / register handover note"></label>
        <button class="tg-btn primary cashier-submit" type="submit">Open cashier shift</button>
      </form>
    @else
      <div class="tg-card" style="padding:14px">
        <div class="tg-grid"><div><span class="tg-kpi-label">Institution</span><strong>{{ $institutions->firstWhere('id',$activeShift->institution_id)->display_name ?? 'Assigned institution' }}</strong></div><div><span class="tg-kpi-label">Opening float</span><strong>₹{{ number_format($activeShift->opening_float,2) }}</strong></div><div><span class="tg-kpi-label">Opened</span><strong>{{ \Carbon\Carbon::parse($activeShift->opened_at)->format('d M Y, h:i A') }}</strong></div></div>
        <form method="POST" action="{{ route('tagore.cashier.shift.close',$activeShift->id) }}" style="margin-top:14px">
          @csrf
          <h3>Count cash by denomination</h3>
          <div class="cashier-filter" style="grid-template-columns:repeat(3,minmax(0,1fr))">
            @foreach([500,200,100,50,20,10,5,2,1] as $note)<label>₹{{ $note }} notes / coins<input type="number" min="0" max="100000" step="1" name="denominations[{{ $note }}]" value="0" required></label>@endforeach
          </div>
          <h3 style="margin-top:18px">Reconcile non-cash settlements</h3>
          <p class="cashier-muted">Compare each mode against the UPI / bank / POS settlement statement. A variance requires an explanation and is sent for Accounts review.</p>
          <div class="cashier-filter" style="grid-template-columns:repeat(2,minmax(0,1fr))">
            @foreach(['upi'=>'UPI / QR','card'=>'Card / POS','cheque'=>'Cheque','bank_transfer'=>'Bank transfer','other'=>'Other'] as $modeKey=>$modeLabel)
              @php($modeTotal = $shiftModeTotals->firstWhere('payment_mode',$modeKey))
              <label>{{ $modeLabel }} expected ₹{{ number_format((float)($modeTotal->amount ?? 0),2) }}
                <input type="number" name="non_cash_actuals[{{ $modeKey }}]" min="0" max="100000000" step="0.01" value="{{ ($modeTotal && (float)$modeTotal->amount > 0) ? '' : '0.00' }}" {{ ($modeTotal && (float)$modeTotal->amount > 0) ? 'required' : '' }}>
              </label>
            @endforeach
          </div>
          <label style="display:grid;gap:5px;margin-top:10px">Variance explanation (mandatory if cash or non-cash totals differ)<input name="variance_note" maxlength="1000" placeholder="Explain shortage / excess / settlement difference"></label>
          <button class="tg-btn primary" type="submit" style="margin-top:12px">Close shift & submit reconciliation</button>
        </form>
      </div>
    @endif
    @if($recentShifts->isNotEmpty())
      <div class="tg-card" style="padding:14px;margin-top:12px"><h3>Recent shift history</h3><div class="tg-table-wrap"><table class="table cashier-table"><thead><tr><th>Shift</th><th>Institution</th><th>Opened</th><th>Closed</th><th>Expected cash</th><th>Counted cash</th><th>Cash variance</th><th>Non-cash reconciliation</th><th>Review</th></tr></thead><tbody>
      @foreach($recentShifts as $shift)<tr><td>#{{ $shift->id }}</td><td>{{ $shift->institution_name }}</td><td>{{ $shift->opened_at }}</td><td>{{ $shift->closed_at ?: 'Open' }}</td><td>₹{{ number_format((float)$shift->expected_cash,2) }}</td><td>₹{{ number_format((float)$shift->actual_cash,2) }}</td><td>₹{{ number_format((float)$shift->cash_variance,2) }}</td><td>{{ $shift->payment_mode_totals_json ? 'Mode totals captured' : 'Not available' }}</td><td>{{ str_replace('_',' ',$shift->review_status) }}</td></tr>@endforeach
      </tbody></table></div></div>
    @endif
  </section>
  @endif
  <section class="tg-grid" aria-label="Cashier performance">
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Collected today</span><span class="tg-kpi-icon">₹</span></div><div class="tg-kpi-value">₹{{ number_format($summary['today_total'],2) }}</div><div class="tg-kpi-meta">{{ number_format($summary['today_count']) }} successful collections</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Collected this month</span><span class="tg-kpi-icon">↗</span></div><div class="tg-kpi-value">₹{{ number_format($summary['month_total'],2) }}</div><div class="tg-kpi-meta">{{ number_format($summary['month_count']) }} successful collections</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-top"><span class="tg-kpi-label">Outstanding fees</span><span class="tg-kpi-icon">!</span></div><div class="tg-kpi-value">₹{{ number_format($summary['outstanding'],2) }}</div><div class="tg-kpi-meta">{{ number_format($summary['students_with_dues']) }} students with dues</div></div>
  </section>
  <section class="tg-section">
    <div class="tg-section-head"><div><h2>Today's collection mix</h2><p>Understand how money reached the counter today.</p></div></div>
    <div class="tg-grid">
    @forelse($modeTotals as $mode)
      <div class="cashier-mode"><span>{{ match($mode->payment_mode){'upi'=>'UPI / QR','card'=>'Card / POS','bank_transfer'=>'Bank transfer','cheque'=>'Cheque','cash'=>'Cash',default=>'Other'} }} <span class="cashier-muted">· {{ $mode->transactions }} payments</span></span><strong>₹{{ number_format($mode->amount,2) }}</strong></div>
    @empty
      <div class="tg-card tg-empty" style="grid-column:1/-1"><strong>No collections yet today</strong><span>Payments will be grouped here as they are recorded.</span></div>
    @endforelse
    </div>
  </section>
  @if($roles->intersect(['OWNER', 'ACCOUNTS', 'CASHIER'])->isNotEmpty())
  <section class="tg-section"><div class="tg-section-head"><div><h2>Family / sibling counter checkout</h2><p>Search one parent, select dues across linked children and issue a separate receipt for each child in one checkout.</p></div><a class="tg-btn primary" href="{{ route('tagore.cashier.family') }}">Open family checkout</a></div></section>
  @endif
  <section class="tg-section" id="quick-collect">
    <div class="tg-section-head"><div><h2>Quick collect</h2><p>Search by student name, admission number or student ID. Record a full or partial payment and issue the receipt immediately.</p></div><span class="tg-status">{{ $dueStudents->count() }} matching students</span></div>
    <form class="tg-card cashier-filter" method="GET" action="{{ route('tagore.cashier.index') }}" style="padding:14px">
      <label>Student search<input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Name, admission no. or ID"></label>
      <label>From date<input type="date" name="from" value="{{ $filters['from'] }}"></label>
      <label>To date<input type="date" name="to" value="{{ $filters['to'] }}"></label>
      <label>Payment mode<select name="mode"><option value="">All modes</option>@foreach(['cash'=>'Cash','upi'=>'UPI / QR','card'=>'Card / POS','cheque'=>'Cheque','bank_transfer'=>'Bank transfer','other'=>'Other'] as $value=>$label)<option value="{{ $value }}" @selected($filters['mode']===$value)>{{ $label }}</option>@endforeach</select></label>
      <button class="tg-btn primary cashier-submit" type="submit">Apply filters</button>
    </form>
    <div class="tg-card" style="padding:14px;margin-top:12px">
      <div class="tg-table-wrap"><table class="table cashier-table"><thead><tr><th>Student</th><th>Institution</th><th>Outstanding</th><th>Record payment</th></tr></thead><tbody>
      @forelse($dueStudents as $student)
        <tr><td><strong>{{ $student->student_name }}</strong><div class="cashier-muted">{{ $student->registration_number ?: 'Student' }} · #{{ $student->student_id }}</div><form method="POST" action="{{ route('tagore.cashier.reminder',$student->student_id) }}" style="margin-top:6px">@csrf<button class="tg-btn" type="submit">Send parent reminder</button></form></td><td>{{ $student->institution }}</td><td><strong>₹{{ number_format($student->outstanding,2) }}</strong></td><td>@if($activeShift && (int)$activeShift->institution_id === (int)$student->institution_id)<form class="cashier-collect" method="POST" action="{{ route('tagore.fees.payment',$student->student_id) }}">@csrf<input type="number" name="amount" min="0.01" max="{{ $student->outstanding }}" step="0.01" placeholder="Amount" required aria-label="Amount"><select name="payment_mode" required aria-label="Payment mode"><option value="cash">Cash</option><option value="upi">UPI</option><option value="card">Card</option><option value="cheque">Cheque</option><option value="bank_transfer">Bank</option><option value="other">Other</option></select><input class="wide" name="reference_number" maxlength="160" placeholder="UPI / cheque / bank reference (optional)" aria-label="Payment reference"><button class="tg-btn primary wide" type="submit">Collect & issue receipt</button></form>@else<span class="cashier-muted">{{ $activeShift ? 'Close the current shift and open one for this institution.' : 'Open a cashier shift before collecting.' }}</span>@endif</td></tr>
      @empty
        <tr><td colspan="4"><div class="tg-empty"><strong>No matching dues</strong><span>Try another search or clear the filters.</span></div></td></tr>
      @endforelse
      </tbody></table></div>
    </div>
  </section>

  <section class="tg-section" id="refund-approvals">
    <div class="tg-section-head"><div><h2>Refund / receipt-void approvals</h2><p>Cashiers request a partial or full reversal against an offline receipt. Owner / Accounts independently approves or rejects; sibling receipts are handled separately so each child's fee balance stays accurate.</p></div></div>
    <div class="tg-card" style="padding:14px"><div class="tg-table-wrap"><table class="table cashier-table">
      <thead><tr><th>Receipt / student</th><th>Requested by</th><th>Reason</th><th>Amount</th><th>Status</th><th>Decision</th></tr></thead><tbody>
      @forelse($refundRequests as $refund)
        <tr><td><strong>{{ $refund->receipt_no ?: '#'.$refund->payment_id }}</strong><div class="cashier-muted">{{ $refund->student_name }}</div></td>
        <td>{{ $refund->requester_name }}<div class="cashier-muted">{{ \Carbon\Carbon::parse($refund->created_at)->format('d M Y, h:i A') }}</div></td>
        <td>{{ $refund->reason }}</td><td><strong>₹{{ number_format((float)$refund->amount,2) }}</strong><div class="cashier-muted">Receipt ₹{{ number_format((float)$refund->payment_amount,2) }}</div></td>
        <td>{{ strtoupper($refund->status) }}@if($refund->refund_reference)<div class="cashier-muted">{{ $refund->refund_reference }} · {{ $refund->refund_date }}</div>@endif</td>
        <td>
          @if($refund->status==='pending' && $roles->intersect(['OWNER','ACCOUNTS'])->isNotEmpty())
            <form method="POST" action="{{ route('tagore.cashier.refunds.decision',$refund->id) }}" class="cashier-collect" style="min-width:300px;grid-template-columns:1fr 1fr">
              @csrf<input type="hidden" name="decision" value="approved">
              <input name="refund_reference" maxlength="160" placeholder="Cash voucher / refund reference" required class="wide">
              <input name="refund_date" type="date" value="{{ now()->toDateString() }}" required>
              <input name="decision_notes" maxlength="2000" placeholder="Approval note (optional)">
              <button class="tg-btn primary wide" type="submit">Approve & reverse fee</button>
            </form>
            <form method="POST" action="{{ route('tagore.cashier.refunds.decision',$refund->id) }}" style="margin-top:6px">
              @csrf<input type="hidden" name="decision" value="rejected">
              <input name="decision_notes" maxlength="2000" placeholder="Reason for rejection" required>
              <button class="tg-btn danger" type="submit">Reject request</button>
            </form>
          @elseif($refund->status==='pending')
            <span class="cashier-muted">Awaiting independent Owner / Accounts approval</span>
          @else
            <span class="cashier-muted">{{ $refund->decision_notes ?: 'Decision recorded' }}</span>
          @endif
        </td></tr>
      @empty
        <tr><td colspan="6"><div class="tg-empty"><strong>No refund requests</strong><span>Requests from your institution scope appear here.</span></div></td></tr>
      @endforelse
      </tbody></table></div></div>
  </section>
  <section class="tg-section" id="transactions">
    <div class="tg-section-head"><div><h2>Collection register</h2><p>Search and review posted payments. Receipt records are immutable; corrections must go through an authorised finance process.</p></div><a class="tg-btn" href="{{ route('tagore.cashier.export',request()->query()) }}">Export CSV ↓</a></div>
    <div class="tg-card" style="padding:14px">
      <div class="tg-table-wrap"><table class="table cashier-table"><thead><tr><th>Receipt</th><th>Student</th><th>Paid at</th><th>Mode</th><th>Reference</th><th>Amount</th><th>Status</th><th>Receipt copy</th><th>Refund / void</th></tr></thead><tbody>
      @forelse($transactions as $payment)
        <tr><td><strong>{{ $payment->receipt_no ?: '—' }}</strong></td><td>{{ $payment->student }}<div class="cashier-muted">{{ $payment->registration_number }}</div></td><td>{{ $payment->paid_at ? \Carbon\Carbon::parse($payment->paid_at)->format('d M Y, h:i A') : '—' }}</td><td>{{ match($payment->payment_mode){'upi'=>'UPI / QR','card'=>'Card / POS','bank_transfer'=>'Bank transfer','cheque'=>'Cheque','cash'=>'Cash',default=>'Other'} }}</td><td>{{ $payment->reference_number ?: '—' }}</td><td><strong>₹{{ number_format($payment->amount,2) }}</strong></td><td>{{ strtoupper($payment->status) }}</td><td><a class="tg-btn" href="{{ route('tagore.fees.receipt',$payment->id) }}">Download ↗</a></td><td>@if($payment->gateway==='offline' && in_array($payment->status,['success','partially_refunded'],true))<form method="POST" action="{{ route('tagore.cashier.refunds.request',$payment->id) }}" style="display:grid;gap:5px;min-width:180px">@csrf<input type="number" name="amount" min="0.01" max="{{ $payment->amount }}" step="0.01" placeholder="Refund amount" required><input name="reason" maxlength="2000" placeholder="Reason for refund / void" required><button class="tg-btn" type="submit">Request approval</button></form>@else<span class="cashier-muted">Gateway refund uses Accounts reconciliation</span>@endif</td></tr>
      @empty
        <tr><td colspan="9"><div class="tg-empty"><strong>No payments in this date range</strong><span>Change the date range or record a collection.</span></div></td></tr>
      @endforelse
      </tbody></table></div>
      <div style="margin-top:14px">{{ $transactions->links() }}</div>
    </div>
  </section>
</main>
</div>
</div>
</body>
</html>
