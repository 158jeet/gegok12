<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Family fee checkout · Tagore ERP</title><link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261216-family-table-scroll2' }}">
<style>
.family-wrap{width:100%;max-width:1440px;box-sizing:border-box;margin:auto;padding:0 24px 50px}.family-search{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px}.family-card{margin-top:14px;padding:16px;border:1px solid var(--tg-line);border-radius:16px;background:var(--tg-card)}.family-child{padding:12px 0;border-top:1px solid var(--tg-line)}.family-child:first-of-type{border-top:0}.family-lines{width:100%;table-layout:fixed;border-collapse:collapse}.family-lines th,.family-lines td{padding:9px 7px;border-bottom:1px solid var(--tg-line);text-align:left;vertical-align:middle}.family-collect{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:14px}.family-collect label{display:grid;gap:5px;font-size:12px;color:var(--tg-muted)}.family-collect input,.family-collect select{min-width:0;width:100%}.family-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.family-muted{color:var(--tg-muted);font-size:12px}
@media(max-width:720px){.family-wrap{padding:0 12px 36px}.family-search,.family-collect{grid-template-columns:1fr}.family-lines{min-width:720px}.family-table-wrap{overflow-x:auto}}
</style><link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div><div class="family-wrap">
<header class="tg-topbar"><a class="tg-brand" href="{{ route('tagore.cashier.index') }}" style="text-decoration:none"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group"><div><strong>Tagore ERP</strong><span>Family counter checkout</span></div></a><a class="tg-btn" href="{{ route('tagore.cashier.index') }}">Cashier home</a></header>
@if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
@if(session('warning'))<div class="tg-alert">{{ session('warning') }}</div>@endif
@if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Fees · family counter</span><h1>One family, one checkout</h1><p>Find a parent once, review linked children's outstanding obligations and allocate one counter collection across siblings. Each child receives their own auditable receipt.</p><div class="family-actions"><span class="tg-status">{{ $activeShift ? 'Active shift · '.$activeShift->institution_id : 'No active cashier shift' }}</span><span class="family-muted">Cashier collections require an open shift for the relevant institution.</span></div></div></section>
<section class="tg-card" style="padding:16px"><form class="family-search" method="GET" action="{{ route('tagore.cashier.family') }}"><label class="tg-field"><span>Parent name, mobile or email; or child name/admission number</span><input type="search" name="q" minlength="2" value="{{ $search }}" placeholder="Search family…" required></label><button class="tg-btn primary" type="submit">Find family</button></form></section>
@if($search !== '')
  @forelse($familyParents as $parentId=>$rows)
    @php($first = $rows->first())
    <section class="family-card">
      <div class="tg-section-head"><div><h2>{{ $first->parent_name }}</h2><p>{{ $first->parent_phone ?: 'No mobile number on file' }} · Parent account #{{ $parentId }}</p></div><span class="tg-status">{{ $rows->pluck('student_id')->unique()->count() }} linked child(ren) with dues</span></div>
      <form method="POST" action="{{ route('tagore.cashier.family.collect') }}">
        @csrf<input type="hidden" name="parent_user_id" value="{{ $parentId }}">
        <div class="family-table-wrap"><table class="family-lines"><thead><tr><th>Select</th><th>Child / institution</th><th>Fee due</th><th>Outstanding</th><th>Collect amount</th><th>Apply to installment</th><th>Due slip</th></tr></thead><tbody>
        @foreach($rows as $index=>$row)
          <tr>
            <td><input type="checkbox" name="allocations[{{ $index }}][selected]" value="1" checked aria-label="Select {{ $row->student_name }} fee"></td>
            <td><strong>{{ $row->student_name }}</strong><div class="family-muted">{{ $row->registration_number ?: 'Student' }} · {{ $row->institution_name }}</div><input type="hidden" name="allocations[{{ $index }}][student_id]" value="{{ $row->student_id }}"><input type="hidden" name="allocations[{{ $index }}][institution_id]" value="{{ $row->institution_id }}"><input type="hidden" name="allocations[{{ $index }}][fee_obligation_id]" value="{{ $row->fee_obligation_id }}"></td>
            <td>{{ $row->due_date ?: '—' }}</td><td><strong>₹{{ number_format((float)$row->outstanding_amount,2) }}</strong></td>
            <td><input type="number" name="allocations[{{ $index }}][amount]" min="0.01" max="{{ $row->outstanding_amount }}" step="0.01" value="{{ number_format((float)$row->outstanding_amount,2,'.','') }}" required aria-label="Collect amount for {{ $row->student_name }}"></td>
            <td><select name="allocations[{{ $index }}][fee_installment_id]"><option value="">Auto / oldest due</option>@foreach(($installments->get($row->fee_obligation_id) ?? collect()) as $installment)<option value="{{ $installment->id }}">{{ $installment->name }} · ₹{{ number_format((float)$installment->outstanding_amount,2) }}</option>@endforeach</select></td>
            <td><a href="{{ route('tagore.fees.due-slip',$row->fee_obligation_id) }}">Due slip</a></td>
          </tr>
        @endforeach
        </tbody></table></div>
        <div class="family-collect"><label>Payment mode<select name="payment_mode" required><option value="cash">Cash</option><option value="upi">UPI / QR</option><option value="card">Card / POS</option><option value="cheque">Cheque</option><option value="bank_transfer">Bank transfer</option><option value="other">Other</option></select></label><label>Reference number<input name="reference_number" maxlength="160" placeholder="UPI / cheque / bank reference"></label><label>Checkout action<button class="tg-btn primary" type="submit">Collect selected family dues</button></label></div>
      </form>
    </section>
  @empty
    <div class="tg-card" style="margin-top:14px;padding:18px"><strong>No outstanding linked family fees found.</strong><p class="family-muted">Try another parent mobile, email or child admission number. Only active parent-child links and institutions in your access scope are searched.</p></div>
  @endforelse
@else
  <div class="tg-card" style="margin-top:14px;padding:18px"><strong>Search a parent to begin.</strong><p class="family-muted">The results include only active linked children with outstanding obligations in institutions you are authorised to access.</p></div>
@endif
</div></body></html>
