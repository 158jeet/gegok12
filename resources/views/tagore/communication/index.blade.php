<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Communication | TagoreK12</title>
  <link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
  <style>
    .tg-communication{max-width:1480px;margin:auto;padding:0 28px 60px}
    .tg-table-scroll{width:100%;overflow-x:auto}
    .tg-table-scroll table{width:100%;min-width:760px;border-collapse:collapse;background:#fff}
    .tg-table-scroll th,.tg-table-scroll td{padding:10px;border-bottom:1px solid #edf2f7;text-align:left;font-size:13px;white-space:nowrap}
    .tg-analytics-grid,.tg-budget-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:16px}
    .tg-analytics-tile,.tg-budget-card{border:1px solid #e8edf3;border-radius:14px;padding:14px;background:#fff;min-width:0}
    .tg-analytics-tile span,.tg-budget-metric span{display:block;color:#64748b;font-size:12px}
    .tg-analytics-tile strong{display:block;font-size:25px;margin-top:5px;color:#172033}
    .tg-budget-card h3{font-size:15px;margin:0 0 12px}
    .tg-budget-metrics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:14px}
    .tg-budget-metric strong{display:block;font-size:17px;margin-top:3px}
    .tg-cost-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:12px}
    .tg-cost-form .tg-field{min-width:0}
    .tg-section-note{font-size:12px;color:#64748b;margin:6px 0 0}
    .tg-cost-status{font-size:11px;font-weight:700;border-radius:999px;padding:5px 8px;background:#f1f5f9;color:#475569}
    @media(max-width:900px){.tg-analytics-grid,.tg-budget-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
    @media(max-width:700px){.tg-communication{padding:0 14px 40px}.tg-form,.tg-cost-form{grid-template-columns:1fr!important}.tg-analytics-grid,.tg-budget-grid{grid-template-columns:1fr}}
  </style>
<link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}"></head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div>
<div class="tg-communication">
  <header class="tg-topbar">
    <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions"><div><strong>Tagore ERP</strong><span>Communication Centre</span></div></a>
    <div style="display:flex;gap:8px;flex-wrap:wrap"><a class="tg-btn" href="{{ route('tagore.communication.preferences') }}">Consent preferences</a><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></div>
  </header>

  @if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif

  <section class="tg-hero"><div><span class="tg-eyebrow">Communication</span><h1>Campaigns & Alerts</h1><p>Manage email, SMS, WhatsApp and push delivery, institution budgets and provider costs.</p></div></section>

  <section class="tg-card">
    <h2>Delivery analytics · {{ now()->format('F Y') }}</h2>
    <div class="tg-analytics-grid">
      <div class="tg-analytics-tile"><span>Total deliveries</span><strong>{{ number_format($deliverySummary->total) }}</strong></div>
      <div class="tg-analytics-tile"><span>Delivered</span><strong>{{ number_format($deliverySummary->sent) }}</strong></div>
      <div class="tg-analytics-tile"><span>Failed</span><strong>{{ number_format($deliverySummary->failed) }}</strong></div>
      <div class="tg-analytics-tile"><span>Suppressed · no consent</span><strong>{{ number_format($deliverySummary->suppressed) }}</strong></div>
      <div class="tg-analytics-tile"><span>Pending</span><strong>{{ number_format($deliverySummary->pending) }}</strong></div>
    </div>
    <p class="tg-section-note">Delivery success rate: <strong>{{ number_format($deliverySummary->success_rate, 1) }}%</strong> · Costed spend this month: <strong>₹{{ number_format($totalSpend, 2) }}</strong> · Unrated deliveries: <strong>{{ number_format($totalUnrated) }}</strong></p>
  </section>

  <section class="tg-card" style="margin-top:18px">
    <h2>Messaging wallet and institution budgets</h2>
    <p class="tg-section-note">Internal budget tracking against recorded provider rates; this is not a prepaid provider balance.</p>
    <div class="tg-budget-grid">
      @foreach($institutions as $institution)
        @php
          $wallet = $wallets->get($institution->id);
          $spend = $costSummary->get($institution->id);
          $budget = (float) ($wallet->monthly_budget ?? 0);
          $spent = (float) ($spend->spent ?? 0);
          $remaining = $budget - $spent;
          $threshold = (float) ($wallet->low_balance_threshold ?? 0);
          $configured = (bool) $wallet;
          $lowBudget = $configured && $budget > 0 && $remaining <= $threshold;
        @endphp
        <article class="tg-budget-card">
          <h3>{{ $institution->display_name }}</h3>
          <div class="tg-budget-metrics">
            <div class="tg-budget-metric"><span>Monthly budget</span><strong>₹{{ number_format($budget, 2) }}</strong></div>
            <div class="tg-budget-metric"><span>Spent this month</span><strong>₹{{ number_format($spent, 2) }}</strong></div>
            <div class="tg-budget-metric"><span>Budget remaining</span><strong>₹{{ number_format($remaining, 2) }}</strong></div>
            <div class="tg-budget-metric"><span>Unrated deliveries</span><strong>{{ number_format((int) ($spend->unrated ?? 0)) }}</strong></div>
          </div>
          <div><span class="tg-cost-status">{{ !$configured ? 'Budget not configured' : ($lowBudget ? 'Low budget threshold reached' : 'Budget configured') }}</span></div>
          @if($isOwner)
            <form class="tg-cost-form" method="POST" action="{{ route('tagore.communication.wallets.save') }}">
              @csrf
              <input type="hidden" name="institution_id" value="{{ $institution->id }}">
              <label class="tg-field"><span>Monthly budget (INR)</span><input type="number" name="monthly_budget" min="0" step="0.01" value="{{ number_format($budget, 2, '.', '') }}" required></label>
              <label class="tg-field"><span>Low-balance threshold (INR)</span><input type="number" name="low_balance_threshold" min="0" step="0.01" value="{{ number_format($threshold, 2, '.', '') }}" required></label>
              <button class="tg-btn primary" type="submit" style="grid-column:1/-1">Save institution budget</button>
            </form>
          @endif
        </article>
      @endforeach
    </div>
  </section>

  @if($isOwner)
    <section class="tg-card" style="margin-top:18px">
      <h2>Provider rate cards</h2>
      <p class="tg-section-note">Institution-specific rates override the global default. Effective periods for the same scope, channel and provider cannot overlap.</p>
      <form class="tg-cost-form" method="POST" action="{{ route('tagore.communication.rates.save') }}">
        @csrf
        <label class="tg-field"><span>Rate scope</span><select name="institution_id"><option value="">Global default</option>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></label>
        <label class="tg-field"><span>Channel</span><select name="channel"><option value="email">Email</option><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option><option value="push">Push</option></select></label>
        <label class="tg-field"><span>Provider</span><select name="provider"><option value="smtp">SMTP</option><option value="twilio">Twilio</option><option value="firebase">Firebase</option></select></label>
        <label class="tg-field"><span>Rate per unit (INR)</span><input type="number" name="unit_rate" min="0" step="0.0001" required></label>
        <label class="tg-field"><span>Effective from</span><input type="date" name="effective_from" value="{{ now()->toDateString() }}" required></label>
        <label class="tg-field"><span>Effective until (optional)</span><input type="date" name="effective_until"></label>
        <input type="hidden" name="currency" value="INR">
        <button class="tg-btn primary" type="submit" style="grid-column:1/-1">Save provider rate</button>
      </form>
      <div class="tg-table-scroll" style="margin-top:16px"><table><thead><tr><th>Scope</th><th>Channel</th><th>Provider</th><th>Rate / unit</th><th>Effective period</th><th>Status</th><th>Action</th></tr></thead><tbody>
        @forelse($rateCards as $rate)
          @php $scopeName = $rate->institution_id ? optional($institutions->firstWhere('id', $rate->institution_id))->display_name : 'Global default'; @endphp
          <tr><td>{{ $scopeName ?: 'Institution scope' }}</td><td>{{ strtoupper($rate->channel) }}</td><td>{{ strtoupper($rate->provider) }}</td><td>₹{{ number_format((float) $rate->unit_rate, 4) }}</td><td>{{ $rate->effective_from }} – {{ $rate->effective_until ?: 'Open ended' }}</td><td>{{ $rate->status }}</td><td>@if($rate->status === 'active')<form method="POST" action="{{ route('tagore.communication.rates.deactivate', $rate->id) }}">@csrf @method('PATCH')<button class="tg-btn" type="submit">Deactivate</button></form>@else — @endif</td></tr>
        @empty
          <tr><td colspan="7">No provider rates configured. Successful deliveries will be marked unrated until a rate is added.</td></tr>
        @endforelse
      </tbody></table></div>
    </section>
  @endif

  @if($canManageTemplates)
    <section class="tg-card" style="margin-top:18px">
      <h2>Broadcast template registry · DLT / WhatsApp approvals</h2>
      <p class="tg-section-note">Use @{{name}}, @{{first_name}} and @{{institution}} as supported variables. SMS approval requires the registered DLT entity, template and sender references. WhatsApp approval requires a Twilio Content SID. Carrier/Meta approval is completed with the provider; this registry records the approved references and blocks unregistered sends. For WhatsApp, the order of named variables must match the numbered placeholders in the Twilio Content template.</p>
      <form class="tg-form" method="POST" action="{{ route('tagore.communication.templates.store') }}">@csrf
        <label class="tg-field"><span>Template scope</span><select name="institution_id">@if($isOwner)<option value="">Group-wide template</option>@endif @foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
        <label class="tg-field"><span>Template name</span><input name="name" maxlength="120" required></label>
        <label class="tg-field"><span>Channel</span><select name="channel"><option value="email">Email</option><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option><option value="push">Push</option></select></label>
        <label class="tg-field"><span>Provider</span><select name="provider"><option value="smtp">SMTP</option><option value="twilio">Twilio</option><option value="firebase">Firebase</option></select></label>
        <label class="tg-field"><span>Language</span><input name="language" value="en" maxlength="12" required></label>
        <label class="tg-field"><span>Email subject (optional)</span><input name="subject" maxlength="190"></label>
        <label class="tg-field"><span>Twilio Content SID / provider template ID</span><input name="provider_template_id" maxlength="120"></label>
        <label class="tg-field"><span>DLT Entity ID</span><input name="dlt_entity_id" maxlength="80"></label>
        <label class="tg-field"><span>DLT Template ID</span><input name="dlt_template_id" maxlength="120"></label>
        <label class="tg-field"><span>DLT Sender ID</span><input name="sender_id" maxlength="32"></label>
        <label class="tg-field"><span>Approval status</span><select name="status"><option value="draft">Draft</option><option value="pending">Pending external approval</option><option value="approved">Approved / ready</option><option value="disabled">Disabled</option></select></label>
        <label class="tg-field" style="grid-column:1/-1"><span>Template body</span><textarea name="body" rows="4" maxlength="10000" required placeholder="Dear @{{first_name}}, ..."></textarea></label>
        <button class="tg-btn primary" type="submit">Save broadcast template</button>
      </form>
      <div class="tg-table-scroll" style="margin-top:18px"><table><thead><tr><th>Template</th><th>Scope</th><th>Channel / provider</th><th>Approval references</th><th>Status</th><th>Edit</th></tr></thead><tbody>
        @forelse($templates as $template)
          @php $templateScope = $template->institution_id ? optional($institutions->firstWhere('id', $template->institution_id))->display_name : 'Group-wide'; @endphp
          <tr>
            <td><strong>{{ $template->name }}</strong><div class="tg-section-note">{{ $template->language }} · {{ $template->subject }}</div></td>
            <td>{{ $templateScope ?: 'Institution scope' }}</td>
            <td>{{ strtoupper($template->channel) }} / {{ strtoupper($template->provider) }}</td>
            <td><div class="tg-section-note">Provider: {{ $template->provider_template_id ?: '—' }}</div><div class="tg-section-note">DLT: {{ $template->dlt_template_id ?: '—' }}</div><div class="tg-section-note">Sender: {{ $template->sender_id ?: '—' }}</div></td>
            <td><span class="tg-cost-status">{{ strtoupper($template->status) }}</span></td>
            <td>
              @if($isOwner || $template->institution_id !== null)
                <details><summary class="tg-btn">Edit</summary>
                  <form class="tg-cost-form" method="POST" action="{{ route('tagore.communication.templates.update', $template->id) }}">@csrf @method('PATCH')
                    <label class="tg-field"><span>Scope</span><select name="institution_id">@if($isOwner)<option value="" @selected($template->institution_id === null)>Group-wide</option>@endif @foreach($institutions as $i)<option value="{{ $i->id }}" @selected((int) $template->institution_id === (int) $i->id)>{{ $i->display_name }}</option>@endforeach</select></label>
                    <label class="tg-field"><span>Name</span><input name="name" value="{{ $template->name }}" maxlength="120" required></label>
                    <label class="tg-field"><span>Channel</span><select name="channel">@foreach(['email','sms','whatsapp','push'] as $channel)<option value="{{ $channel }}" @selected($template->channel === $channel)>{{ strtoupper($channel) }}</option>@endforeach</select></label>
                    <label class="tg-field"><span>Provider</span><select name="provider">@foreach(['smtp','twilio','firebase'] as $provider)<option value="{{ $provider }}" @selected($template->provider === $provider)>{{ strtoupper($provider) }}</option>@endforeach</select></label>
                    <label class="tg-field"><span>Language</span><input name="language" value="{{ $template->language }}" maxlength="12" required></label>
                    <label class="tg-field"><span>Subject</span><input name="subject" value="{{ $template->subject }}" maxlength="190"></label>
                    <label class="tg-field"><span>Provider Content SID</span><input name="provider_template_id" value="{{ $template->provider_template_id }}" maxlength="120"></label>
                    <label class="tg-field"><span>DLT Entity ID</span><input name="dlt_entity_id" value="{{ $template->dlt_entity_id }}" maxlength="80"></label>
                    <label class="tg-field"><span>DLT Template ID</span><input name="dlt_template_id" value="{{ $template->dlt_template_id }}" maxlength="120"></label>
                    <label class="tg-field"><span>Sender ID</span><input name="sender_id" value="{{ $template->sender_id }}" maxlength="32"></label>
                    <label class="tg-field"><span>Status</span><select name="status">@foreach(['draft','pending','approved','disabled'] as $status)<option value="{{ $status }}" @selected($template->status === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
                    <label class="tg-field" style="grid-column:1/-1"><span>Body</span><textarea name="body" rows="4" maxlength="10000" required>{{ $template->body }}</textarea></label>
                    <button class="tg-btn primary" type="submit" style="grid-column:1/-1">Update template</button>
                  </form>
                </details>
              @else
                —
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="6">No templates registered. Create an approved template before sending SMS or WhatsApp.</td></tr>
        @endforelse
      </tbody></table></div>
    </section>
  @endif

  <section class="tg-card" style="margin-top:18px">
    <h2>Create campaign</h2>
    <form class="tg-form" method="POST" action="{{ route('tagore.communication.create') }}">@csrf
      <label class="tg-field"><span>Institution</span><select name="institution_id" required>@foreach($institutions as $i)<option value="{{ $i->id }}">{{ $i->display_name }}</option>@endforeach</select></label>
      <label class="tg-field"><span>Title</span><input name="title" required></label>
      <label class="tg-field"><span>Channel</span><select name="channel"><option value="email">Email</option><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option><option value="push">Push</option></select></label>
      <label class="tg-field"><span>Purpose</span><select name="message_type"><option value="transactional">Essential / transactional</option><option value="marketing">Marketing (explicit opt-in required)</option></select></label>
      <label class="tg-field"><span>Approved template</span><select name="template_id"><option value="">No template (email / push only)</option>@foreach($templates->where('status', 'approved') as $template)<option value="{{ $template->id }}">{{ strtoupper($template->channel) }} · {{ $template->name }} · {{ $template->institution_id ? (optional($institutions->firstWhere('id', $template->institution_id))->display_name ?: 'Institution') : 'Group-wide' }}</option>@endforeach</select></label>
      <label class="tg-field"><span>Scheduled at</span><input type="datetime-local" name="scheduled_at"></label>
      <label class="tg-field" style="grid-column:1/-1"><span>Recipient user IDs (comma-separated)</span><input id="tgAudienceUsers" inputmode="numeric" placeholder="e.g. 101, 102, 103"></label>
      <label class="tg-field" style="grid-column:1/-1"><span>Recipient group IDs (comma-separated)</span><input id="tgAudienceGroups" inputmode="numeric" placeholder="e.g. 2, 4"></label>
      <input type="hidden" name="audience_json" id="tgAudienceJson" required>
      <div class="tg-section-note" id="tgAudiencePreview" role="status" aria-live="polite" style="grid-column:1/-1">Choose user IDs or group IDs, then preview the recipient count before creating a campaign.</div>
      <button class="tg-btn" type="button" id="tgAudiencePreviewButton">Preview recipients</button>
      <label class="tg-field" style="grid-column:1/-1"><span>Message · freeform email/push only when no template is selected</span><textarea name="message" rows="5"></textarea></label>
      <p class="tg-section-note" style="grid-column:1/-1">SMS and WhatsApp campaigns must use an approved registered template. Template changes after scheduling invalidate the pending campaign and require a new one.</p>
      <button class="tg-btn primary" type="submit">Create / send campaign</button>
    </form>
  </section>

  <section class="tg-card" style="margin-top:18px">
    <h2>Campaign history</h2>
    <div class="tg-table-scroll"><table><thead><tr><th>Title</th><th>Institution</th><th>Channel</th><th>Template</th><th>Status</th><th>Sent</th><th>Failed</th><th>Suppressed</th><th>Cost (INR)</th><th>Unrated</th><th>Action</th></tr></thead><tbody>
      @forelse($campaigns as $campaign)
        @php $campaignCost = $campaignCosts->get($campaign->id); @endphp
        <tr><td>{{ $campaign->title }}</td><td>{{ $campaign->institution_name }}</td><td>{{ strtoupper($campaign->channel) }}</td><td>{{ $campaign->template_name ?: 'Freeform' }}</td><td>{{ $campaign->status }}</td><td>{{ $campaign->sent_count }}</td><td>{{ $campaign->failed_count }}</td><td>{{ (int) ($campaign->suppressed_count ?? 0) }}</td><td>₹{{ number_format((float) ($campaignCost->amount ?? 0), 2) }}</td><td>{{ (int) ($campaignCost->unrated ?? 0) }}</td><td><a class="tg-btn" href="{{ route('tagore.communication.campaign.show', $campaign->id) }}">Delivery report</a> @if(in_array($campaign->status, ['queued', 'scheduled', 'partial', 'sending']))<form method="POST" action="{{ route('tagore.communication.send', $campaign->id) }}" style="display:inline">@csrf @method('PATCH')<button class="tg-btn">Send / retry</button></form>@else — @endif</td></tr>
      @empty
        <tr><td colspan="11">No campaigns yet.</td></tr>
      @endforelse
    </tbody></table></div>
  </section>
</div>
<script>
(() => {
  const form = document.querySelector('form[action="{{ route('tagore.communication.create') }}"]');
  if (!form) return;
  const users = document.getElementById('tgAudienceUsers');
  const groups = document.getElementById('tgAudienceGroups');
  const payload = document.getElementById('tgAudienceJson');
  const preview = document.getElementById('tgAudiencePreview');
  const button = document.getElementById('tgAudiencePreviewButton');
  const institution = form.querySelector('[name="institution_id"]');
  const channel = form.querySelector('[name="channel"]');
  const messageType = form.querySelector('[name="message_type"]');
  const csrf = form.querySelector('[name="_token"]')?.value;
  const ids = value => [...new Set(value.split(',').map(v => Number(v.trim())).filter(v => Number.isSafeInteger(v) && v > 0))];
  const build = () => {
    const audience = {};
    const userIds = ids(users.value);
    const groupIds = ids(groups.value);
    if (userIds.length) audience.user_ids = userIds;
    if (groupIds.length) audience.usergroup_ids = groupIds;
    payload.value = JSON.stringify(audience);
    return audience;
  };
  users.addEventListener('input', () => { build(); preview.textContent = 'Audience changed. Preview again before sending.'; });
  groups.addEventListener('input', () => { build(); preview.textContent = 'Audience changed. Preview again before sending.'; });
  [institution, channel, messageType].forEach(input => input.addEventListener('change', () => { preview.textContent = 'Campaign scope or purpose changed. Preview again before sending.'; }));
  button.addEventListener('click', async () => {
    const audience = build();
    if (!audience.user_ids && !audience.usergroup_ids) {
      preview.textContent = 'Enter at least one valid user ID or group ID.';
      return;
    }
    button.disabled = true;
    preview.textContent = 'Checking institution-scoped recipients…';
    try {
      const response = await fetch("{{ route('tagore.communication.audience.preview') }}", {
        method: 'POST',
        headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},
        body: JSON.stringify({institution_id: institution.value, channel: channel.value, message_type: messageType.value, audience_json: JSON.stringify(audience)})
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Recipient preview failed.');
      preview.textContent = result.recipient_count + ' active recipient(s) match this institution. ' +
        result.eligible_recipient_count + ' eligible; ' + result.suppressed_for_missing_consent + ' will be suppressed for missing marketing consent.' +
        (result.excluded_user_ids ? ' ' + result.excluded_user_ids + ' requested user ID(s) are outside this institution or inactive.' : '');
    } catch (error) {
      preview.textContent = error.message || 'Unable to preview recipients. Please retry.';
    } finally {
      button.disabled = false;
    }
  });
  build();
})();
</script>
</body>
</html>