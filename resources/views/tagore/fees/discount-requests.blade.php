<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Fee discount requests · Tagore ERP</title>
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
</head>
<body class="tg-app">
<div class="tg-shell">
<header class="tg-topbar">
  <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none">
    <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group">
    <div><strong>Tagore ERP</strong><span>Finance · Fee discount approvals</span></div>
  </a>
  <div class="tg-top-actions">
    <div class="tg-user"><div class="tg-avatar">{{ strtoupper(substr(auth()->user()->name ?? 'T',0,1)) }}</div><span>{{ auth()->user()->name ?? 'User' }}</span></div>
    <a class="tg-btn" href="{{ route('tagore.profile.edit') }}">My profile</a>
    <a class="tg-btn" href="{{ route('tagore.dashboard') }}">← Dashboard</a>
  </div>
</header>
<div class="tg-layout">
<aside class="tg-sidebar">
  <div class="tg-side-label">Workspace</div>
  <a class="tg-side-link" href="{{ route('tagore.dashboard') }}">⌂ Overview</a>
  @if($canManage)
    <a class="tg-side-link" href="{{ route('tagore.fees.manage') }}">₹ Fee management</a>
    <a class="tg-side-link" href="{{ route('tagore.fees.accounts') }}">▤ Accounts</a>
  @endif
  <a class="tg-side-link active" href="{{ route('tagore.fees.discount-requests.index') }}">⇄ Fee discount requests</a>
</aside>
<main class="tg-main">
  <section class="tg-hero">
    <h1>Fee discount requests</h1>
    <p>Teachers submit documented requests. An authorised manager independently approves or rejects them. Approved discounts update the fee obligation, line items and unpaid installments together.</p>
  </section>

  @if(session('success'))
    <div class="tg-card" role="status" style="border-left:4px solid #16865b;margin-bottom:16px">{{ session('success') }}</div>
  @endif
  @if($errors->any())
    <div class="tg-card" role="alert" style="border-left:4px solid #c33;margin-bottom:16px">
      <strong>Could not complete this action.</strong>
      <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
  @endif

  @if(!$canManage)
  <section class="tg-section">
    <div class="tg-section-head">
      <div><h2>Submit a request</h2><p>Only outstanding fee obligations for students in your assigned classes are available.</p></div>
    </div>
    <div class="tg-card" style="padding:20px">
      <form method="POST" action="{{ route('tagore.fees.discount-requests.store') }}" class="tg-form">
        @csrf
        <div class="tg-field" style="grid-column:1/-1">
          <label for="fee_obligation_id">Student and fee obligation</label>
          <select id="fee_obligation_id" name="fee_obligation_id" required>
            <option value="">Select a student fee obligation</option>
            @foreach($obligations as $obligation)
              <option value="{{ $obligation->id }}" @selected(old('fee_obligation_id') == $obligation->id)>
                {{ $obligation->student_name }} · {{ $obligation->institution_name }} · Due {{ $obligation->due_date ?: 'not set' }} · Outstanding ₹{{ number_format((float)$obligation->outstanding_amount,2) }}
              </option>
            @endforeach
          </select>
          @if($obligations->isEmpty())
            <small>No outstanding fee obligations are currently available for your assigned classes.</small>
          @endif
        </div>
        <div class="tg-field">
          <label for="requested_amount">Discount amount (₹)</label>
          <input id="requested_amount" name="requested_amount" type="number" min="0.01" step="0.01" value="{{ old('requested_amount') }}" required>
        </div>
        <div class="tg-field" style="grid-column:1/-1">
          <label for="reason">Reason and supporting context</label>
          <textarea id="reason" name="reason" rows="3" minlength="8" maxlength="2000" required>{{ old('reason') }}</textarea>
        </div>
        <div class="tg-field" style="grid-column:1/-1">
          <button class="tg-btn primary" type="submit" @disabled($obligations->isEmpty())>Submit for independent approval</button>
        </div>
      </form>
    </div>
  </section>
  @else
  <section class="tg-grid" aria-label="Fee discount request summary">
    <div class="tg-card tg-kpi"><div class="tg-kpi-label">Pending review</div><div class="tg-kpi-value">{{ $requests->where('status','pending')->count() }}</div><div class="tg-kpi-meta">Awaiting independent decision</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-label">Approved</div><div class="tg-kpi-value">{{ $requests->where('status','approved')->count() }}</div><div class="tg-kpi-meta">Applied to fee ledgers</div></div>
    <div class="tg-card tg-kpi"><div class="tg-kpi-label">Rejected</div><div class="tg-kpi-value">{{ $requests->where('status','rejected')->count() }}</div><div class="tg-kpi-meta">Decision recorded with reason</div></div>
  </section>
  @endif

  <section class="tg-section">
    <div class="tg-section-head">
      <div><h2>{{ $canManage ? 'Institution approval queue' : 'My submitted requests' }}</h2><p>{{ $canManage ? 'Requests are restricted to your authorised institutions. You cannot decide a request you submitted yourself.' : 'Track the decision and amount approved for each request.' }}</p></div>
      <span class="tg-status">{{ $requests->count() }} requests</span>
    </div>
    <div class="tg-card">
      <div class="tg-table-wrap">
        <table class="table">
          <thead><tr>
            <th>Request</th><th>Student / institution</th><th>Requested by</th><th>Requested</th><th>Approved</th><th>Status</th><th>Reason / decision</th>
            @if($canManage)<th>Decision</th>@endif
          </tr></thead>
          <tbody>
          @forelse($requests as $item)
            <tr>
              <td><strong>#{{ $item->id }}</strong><div class="tg-kpi-meta">{{ \Carbon\Carbon::parse($item->created_at)->format('d M Y, h:i A') }}</div></td>
              <td><strong>{{ $item->student_name }}</strong><div class="tg-kpi-meta">{{ $item->institution_name }}</div></td>
              <td>{{ $item->requester_name }}</td>
              <td>₹{{ number_format((float)$item->requested_amount,2) }}</td>
              <td>{{ $item->approved_amount === null ? '—' : '₹'.number_format((float)$item->approved_amount,2) }}</td>
              <td><span class="tg-status {{ $item->status === 'approved' ? 'success' : ($item->status === 'pending' ? 'warning' : '') }}">{{ ucfirst($item->status) }}</span>
                @if($item->decider_name)<div class="tg-kpi-meta">By {{ $item->decider_name }}</div>@endif
              </td>
              <td><div>{{ $item->reason }}</div>@if($item->decision_note)<div class="tg-kpi-meta">Decision: {{ $item->decision_note }}</div>@endif</td>
              @if($canManage)
              <td style="min-width:260px">
                @if($item->status === 'pending' && (int)$item->requested_by !== (int)auth()->id())
                  <form method="POST" action="{{ route('tagore.fees.discount-requests.decision', $item->id) }}" class="tg-form">
                    @csrf @method('PATCH')
                    <div class="tg-field"><label>Decision</label><select name="decision" required><option value="approved">Approve</option><option value="rejected">Reject</option></select></div>
                    <div class="tg-field"><label>Approved amount (₹)</label><input type="number" name="approved_amount" min="0.01" max="{{ $item->requested_amount }}" step="0.01" value="{{ $item->requested_amount }}"></div>
                    <div class="tg-field"><label>Decision note (required for rejection)</label><input type="text" name="decision_note" maxlength="2000"></div>
                    <button class="tg-btn primary" type="submit">Record decision</button>
                  </form>
                @elseif($item->status === 'pending')
                  <span class="tg-status warning">Requester cannot self-approve</span>
                @else
                  <span class="tg-kpi-meta">Decision locked</span>
                @endif
              </td>
              @endif
            </tr>
          @empty
            <tr><td colspan="{{ $canManage ? 8 : 7 }}"><div class="tg-empty"><strong>No fee discount requests</strong><span>New requests and their decisions will appear here.</span></div></td></tr>
          @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </section>
</main>
</div>
</div>
</body>
</html>
