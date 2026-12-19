<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Campaign delivery report | Tagore ERP</title>
  <link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261219-communication-report1' }}">
  <link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}">
  <style>
    .tg-communication-report{max-width:1480px;margin:auto;padding:0 28px 60px}
    .tg-report-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin:16px 0}
    .tg-report-kpi{min-width:0;padding:16px;border:1px solid #e7edf4;border-radius:14px;background:#fff}
    .tg-report-kpi span{display:block;color:#64748b;font-size:12px}
    .tg-report-kpi strong{display:block;font-size:25px;margin-top:5px;color:#172033}
    .tg-report-table{width:100%;overflow-x:auto}
    .tg-report-table table{width:100%;min-width:760px;border-collapse:collapse;background:#fff}
    .tg-report-table th,.tg-report-table td{padding:11px 12px;border-bottom:1px solid #edf2f7;text-align:left;font-size:13px;white-space:nowrap}
    .tg-report-message{margin-top:14px;padding:14px;border:1px solid #e7edf4;border-radius:12px;background:#f8fafc;white-space:pre-wrap;overflow-wrap:anywhere}
    .tg-report-meta{font-size:12px;color:#64748b}
    @media(max-width:900px){.tg-report-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}}
    @media(max-width:640px){.tg-communication-report{padding:0 14px 40px}.tg-report-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
  </style>
</head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div>
<div class="tg-communication-report">
  <header class="tg-topbar">
    <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none">
      <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions">
      <div><strong>Tagore ERP</strong><span>Communication Centre</span></div>
    </a>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="tg-btn" href="{{ route('tagore.communication.index') }}">All campaigns</a>
      <a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a>
    </div>
  </header>

  <section class="tg-hero">
    <div>
      <span class="tg-eyebrow">Campaign delivery report</span>
      <h1>{{ $campaign->title }}</h1>
      <p>{{ $campaign->institution_name }} · {{ strtoupper($campaign->channel) }} · {{ ucfirst($campaign->status) }}</p>
    </div>
  </section>

  <section class="tg-card">
    <div class="tg-section-head">
      <div><h2>Recipient delivery status</h2><p>Individual delivery outcomes and retry history for this institution-scoped campaign.</p></div>
      <a class="tg-btn" href="{{ route('tagore.communication.index') }}">Back to campaign history</a>
    </div>
    <div class="tg-report-kpis">
      <div class="tg-report-kpi"><span>Total recipients</span><strong>{{ number_format((int) ($deliverySummary->total ?? 0)) }}</strong></div>
      <div class="tg-report-kpi"><span>Delivered / sent</span><strong>{{ number_format((int) ($deliverySummary->successful ?? 0)) }}</strong></div>
      <div class="tg-report-kpi"><span>Failed</span><strong>{{ number_format((int) ($deliverySummary->failed ?? 0)) }}</strong></div>
      <div class="tg-report-kpi"><span>Suppressed</span><strong>{{ number_format((int) ($deliverySummary->suppressed ?? 0)) }}</strong></div>
      <div class="tg-report-kpi"><span>Pending</span><strong>{{ number_format((int) ($deliverySummary->pending ?? 0)) }}</strong></div>
    </div>

    <details style="margin:14px 0">
      <summary>View campaign message</summary>
      <div class="tg-report-message">{{ $campaign->message }}</div>
    </details>

    <div class="tg-report-table">
      <table>
        <thead><tr><th>Recipient</th><th>Channel</th><th>Status</th><th>Attempts</th><th>Last attempt</th><th>Sent at</th><th>Delivered at</th></tr></thead>
        <tbody>
          @forelse($deliveries as $delivery)
            <tr>
              <td><strong>{{ $delivery->recipient_name }}</strong></td>
              <td>{{ strtoupper($delivery->channel) }}</td>
              <td><span class="tg-status {{ $delivery->status === 'failed' ? 'danger' : (in_array($delivery->status, ['sent','delivered','read'], true) ? 'success' : 'warning') }}">{{ ucfirst($delivery->status) }}</span></td>
              <td>{{ (int) ($delivery->attempt_count ?? 0) }}</td>
              <td>{{ $delivery->last_attempt_at ? \Carbon\Carbon::parse($delivery->last_attempt_at)->format('d M Y, h:i A') : '—' }}</td>
              <td>{{ $delivery->sent_at ? \Carbon\Carbon::parse($delivery->sent_at)->format('d M Y, h:i A') : '—' }}</td>
              <td>{{ $delivery->delivered_at ? \Carbon\Carbon::parse($delivery->delivered_at)->format('d M Y, h:i A') : '—' }}</td>
            </tr>
          @empty
            <tr><td colspan="7">No recipient delivery records have been created for this campaign yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    <div style="margin-top:16px">{{ $deliveries->links() }}</div>
  </section>
</div>
</body>
</html>
