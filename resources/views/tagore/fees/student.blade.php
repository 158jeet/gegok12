<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Fees — {{ $student->name }}</title>
    <style>body{font-family:system-ui,sans-serif;background:#f6f7f9;margin:0;color:#17202a}.wrap{max-width:1100px;margin:30px auto;padding:0 18px}.card{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:20px;margin-bottom:18px}.grid{display:grid;grid-template-columns:repeat(6,1fr);gap:10px}.metric{padding:14px;background:#f8fafc;border-radius:10px}.metric b{display:block;font-size:20px;margin-top:5px}.table{width:100%;border-collapse:collapse}.table th,.table td{text-align:left;padding:10px;border-bottom:1px solid #eee}.due{font-weight:700}.muted{color:#6b7280}.pay{display:flex;gap:12px;align-items:end;flex-wrap:wrap}.pay input{padding:11px;border:1px solid #d1d5db;border-radius:8px}.pay button{padding:11px 18px;border:0;border-radius:8px;cursor:pointer}.success{padding:12px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:8px;margin-bottom:18px}.error{padding:12px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;margin-bottom:18px}@media(max-width:800px){.grid{grid-template-columns:repeat(2,1fr)}.table{font-size:13px}}
    @media(max-width:760px){.wrap{width:100%;max-width:100%;box-sizing:border-box;margin:12px auto;overflow-x:clip}.wrap>.card,.wrap>.grid{min-width:0;max-width:100%}.wrap>.card{overflow:hidden}.wrap table{display:block;width:100%;max-width:100%;overflow-x:auto;white-space:nowrap}.wrap .grid{grid-template-columns:repeat(2,minmax(0,1fr))}}</style>

    <link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<style>body.tg-app .metric{background:#222d3a!important;color:#edf2f7!important}body.tg-app .metric b{color:#fff!important}body.tg-app .muted{color:#a2afbf!important}</style><link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div><div class="wrap">
    <header class="tg-topbar">
      <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none">
        <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions">
        <div><strong>Tagore ERP</strong><span>Fee statement</span></div>
      </a>
      @if($roles->contains('PARENT'))
        <a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">← Parent home</a>
      @else
        <a class="tg-btn" href="{{ route('tagore.dashboard') }}">← ERP Home</a>
      @endif
    </header>
    @if(session('success'))<div class="success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="error">{{ session('error') }}</div>@endif
    <div class="card"><h1>Fee Statement</h1><div>{{ $student->name }}</div><div class="muted">{{ $student->institution }} · Student #{{ $student->id }}</div></div>
    @if(isset($familyBalances) && $familyBalances->isNotEmpty())
    <div class="card" aria-labelledby="family-fee-summary-title">
        <h2 id="family-fee-summary-title">Family fee summary</h2>
        <p class="muted">All active children linked to each parent account, combined into one balance.</p>
        <table class="table"><thead><tr><th>Parent / guardian</th><th>Children</th><th>Total payable</th><th>Total paid</th><th>Total outstanding</th></tr></thead><tbody>
        @foreach($familyBalances as $family)
        <tr><td>{{ $family->parent_name }}</td><td>{{ $family->children_count }}</td><td>₹{{ number_format($family->payable,2) }}</td><td>₹{{ number_format($family->paid,2) }}</td><td class="due">₹{{ number_format($family->outstanding,2) }}</td></tr>
        @endforeach
        </tbody></table>
    </div>
    @endif
    <div class="grid">
        <div class="metric">Gross<b>₹{{ number_format($summary['gross'],2) }}</b></div>
        <div class="metric">Discount<b>₹{{ number_format($summary['discount'],2) }}</b></div>
        <div class="metric">Concession<b>₹{{ number_format($summary['concession'],2) }}</b></div>
        <div class="metric">Payable<b>₹{{ number_format($summary['payable'],2) }}</b></div>
        <div class="metric">Paid<b>₹{{ number_format($summary['paid'],2) }}</b></div>
        <div class="metric">Outstanding<b class="due">₹{{ number_format($summary['outstanding'],2) }}</b></div>
    </div>
    @if($roles->contains('PARENT') && $summary['outstanding'] > 0)
    <div class="card">
      <h2>Pay selected fee amounts</h2>
      <p class="muted">Enter the amount you want to pay against each outstanding fee. You can pay one fee partly or combine selected fees. The total is calculated before checkout.</p>
      <form method="POST" action="{{ route('tagore.payments.initiate',['studentId'=>$student->id]) }}" id="selected-fee-payment">@csrf
        <div style="overflow-x:auto"><table class="table"><thead><tr><th>Due date</th><th>Fee / obligation</th><th>Outstanding</th><th>Pay now</th></tr></thead><tbody>
        @foreach($fees as $index => $fee)
          @if((float)$fee->outstanding_amount > 0)
          <tr>
            <td>{{ $fee->due_date ? \Carbon\Carbon::parse($fee->due_date)->format('d M Y') : '—' }}</td>
            <td>Fee #{{ $fee->id }}</td>
            <td>₹{{ number_format($fee->outstanding_amount,2) }}</td>
            <td>
              <label><input class="fee-select" type="checkbox" aria-label="Select fee {{ $fee->id }}"> Select</label>
              <input class="fee-allocation" type="number" name="allocations[{{ $index }}][amount]" min="0.01" max="{{ number_format($fee->outstanding_amount,2,'.','') }}" step="0.01" value="" disabled inputmode="decimal" aria-label="Amount to pay for fee {{ $fee->id }}">
              <input class="fee-obligation-id" type="hidden" name="allocations[{{ $index }}][fee_obligation_id]" value="{{ $fee->id }}" disabled>
            </td>
          </tr>
          @endif
        @endforeach
        </tbody></table></div>
        <label style="display:block;margin:14px 0">Total payment amount<br><input id="selected-fee-total" type="number" name="amount" min="1" max="{{ $summary['outstanding'] }}" step="0.01" readonly required></label>
        <button type="submit">Proceed to Payment</button>
      </form>
      <div class="muted" style="margin-top:10px">Only the amounts entered above will be reserved and charged. Active checkouts cannot reserve the same outstanding balance twice.</div>
    </div>
    <script>
    (() => {
      const form = document.getElementById('selected-fee-payment');
      if (!form) return;
      const rows = Array.from(form.querySelectorAll('tbody tr'));
      const inputs = Array.from(form.querySelectorAll('.fee-allocation'));
      const total = document.getElementById('selected-fee-total');
      const update = () => {
        const sum = inputs.filter(input => !input.disabled).reduce((value, input) => value + Math.round((Number(input.value) || 0) * 100), 0);
        total.value = (sum / 100).toFixed(2);
      };
      rows.forEach(row => {
        const select = row.querySelector('.fee-select');
        const amount = row.querySelector('.fee-allocation');
        const obligation = row.querySelector('.fee-obligation-id');
        select.addEventListener('change', () => {
          amount.disabled = !select.checked;
          amount.required = select.checked;
          obligation.disabled = !select.checked;
          if (!select.checked) amount.value = '';
          update();
        });
        amount.addEventListener('input', update);
      });
      form.addEventListener('submit', event => {
        update();
        if (Number(total.value) < 1) {
          event.preventDefault();
          total.setCustomValidity('Enter an amount against at least one fee.');
          total.reportValidity();
        } else {
          total.setCustomValidity('');
        }
      });
    })();
    </script>
    @endif
    <div class="card"><h2>Fee obligations</h2><table class="table"><tr><th>Due date</th><th>Gross</th><th>Discount</th><th>Concession</th><th>Payable</th><th>Paid</th><th>Balance</th><th>Status</th></tr>@forelse($fees as $fee)<tr><td>{{ $fee->due_date ? \Carbon\Carbon::parse($fee->due_date)->format('d M Y') : '—' }}</td><td>₹{{ number_format($fee->gross_amount,2) }}</td><td>₹{{ number_format($fee->discount_amount,2) }}</td><td>₹{{ number_format($fee->concession_amount,2) }}</td><td>₹{{ number_format($fee->net_amount,2) }}</td><td>₹{{ number_format($fee->paid_amount,2) }}</td><td class="due">₹{{ number_format($fee->outstanding_amount,2) }}</td><td>{{ ucfirst($fee->status) }}</td></tr>@empty<tr><td colspan="8">No fee obligations recorded.</td></tr>@endforelse</table></div>
    <div class="card"><h2>Fee heads</h2><table class="table"><tr><th>Head</th><th>Gross</th><th>Discount</th><th>Concession</th><th>Payable</th><th>Paid</th><th>Balance</th></tr>@forelse($items as $item)<tr><td>{{ $item->fee_head }}</td><td>₹{{ number_format($item->gross_amount,2) }}</td><td>₹{{ number_format($item->discount_amount,2) }}</td><td>₹{{ number_format($item->concession_amount,2) }}</td><td>₹{{ number_format($item->net_amount,2) }}</td><td>₹{{ number_format($item->paid_amount,2) }}</td><td>₹{{ number_format($item->outstanding_amount,2) }}</td></tr>@empty<tr><td colspan="7">No fee-head details recorded.</td></tr>@endforelse</table></div>
    @unless($roles->contains('PARENT') || $roles->contains('STUDENT'))
    <div class="card"><h2>Payment history</h2><table class="table"><tr><th>Receipt</th><th>Date</th><th>Mode</th><th>Reference</th><th>Amount</th></tr>@forelse($payments as $payment)<tr><td>{{ $payment->receipt_no ?: '—' }}</td><td>{{ $payment->paid_at ? \Carbon\Carbon::parse($payment->paid_at)->format('d M Y H:i') : '—' }}</td><td>{{ ucfirst(str_replace('_',' ',$payment->payment_mode ?: $payment->gateway ?: '—')) }}</td><td>{{ $payment->reference_number ?: '—' }}</td><td>₹{{ number_format($payment->amount,2) }}</td></tr>@empty<tr><td colspan="5">No successful payments recorded.</td></tr>@endforelse</table></div>
    @endunless
</div></body></html>
