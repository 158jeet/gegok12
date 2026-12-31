@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261230-hostel-close' }}">
<div class="tg-app"><div class="tg-shell">
  @if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
  <section class="tg-hero">
    <div><span class="tg-eyebrow">Hostel operations · daily assurance</span><h1>Hostel daily close</h1><p>Review roll calls, outpasses, incidents, maintenance, laundry returns and hygiene before recording the superintendent's day-end attestation.</p>
      <a class="tg-btn" href="{{ route('tagore.hostel.index', ['institution_id' => $institutionId]) }}">Back to hostel command centre</a>
    </div>
  </section>
  <section class="tg-card" style="padding:16px;margin-bottom:16px">
    <form method="GET" action="{{ route('tagore.hostel.daily-close.index') }}" class="tg-form" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
      <label class="tg-field"><span>Institution</span><select name="institution_id">@foreach($institutions as $institution)<option value="{{ $institution->id }}" @selected((int)$institution->id===$institutionId)>{{ $institution->display_name }}</option>@endforeach</select></label>
      <div class="tg-field"><span>Operating date</span><strong>{{ $date }}</strong></div>
      <button class="tg-btn primary">Load day</button>
    </form>
  </section>
  <section class="tg-grid" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
    @foreach([['Active residents',$snapshot['active_residents']],['Roll calls recorded',$snapshot['roll_call_recorded'].' / '.$snapshot['roll_call_expected']],['Pending outpasses',$snapshot['pending_outpasses']],['Open incidents',$snapshot['open_incidents']],['Open maintenance',$snapshot['open_maintenance']],['Laundry awaiting acknowledgement',$snapshot['laundry_not_acknowledged']]] as $stat)
      <div class="tg-card tg-kpi"><strong style="font-size:24px">{{ $stat[1] }}</strong><span>{{ $stat[0] }}</span></div>
    @endforeach
  </section>
  <section class="tg-section">
    <div class="tg-section-head"><div><h2>Resident laundry acknowledgements</h2><p>Staff return status is not proof of handover. Residents must acknowledge receipt from their own account.</p></div></div>
    <div class="tg-card" style="padding:16px;overflow:auto">
      <table class="tg-table" style="width:100%"><thead><tr><th>Ticket</th><th>Resident</th><th>Items</th><th>Returned</th><th>Handover</th></tr></thead><tbody>
      @forelse($laundry as $ticket)
        <tr><td>{{ $ticket->ticket_no }}</td><td>{{ $ticket->resident_name }}</td><td>{{ $ticket->items_summary }} ({{ $ticket->item_count }})</td><td>{{ $ticket->returned_at }}</td><td><span class="tg-status warning">Awaiting resident acknowledgement</span></td></tr>
      @empty<tr><td colspan="5">No returned laundry is awaiting acknowledgement.</td></tr>@endforelse
      </tbody></table>
    </div>
  </section>
  <section class="tg-section">
    <div class="tg-section-head"><div><h2>Day-end attestation</h2><p>All five checks are mandatory. Outstanding exceptions require a written action/owner before the close can be submitted.</p></div></div>
    <div class="tg-card" style="padding:18px">
      @if($alreadyClosed)
        <div class="tg-alert success">This institution's day is already closed. A second close is blocked to preserve the signed snapshot.</div>
      @else
      <form method="POST" action="{{ route('tagore.hostel.daily-close.store') }}" class="tg-form">
        @csrf<input type="hidden" name="institution_id" value="{{ $institutionId }}"><input type="hidden" name="close_date" value="{{ $date }}">
        <div class="tg-grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
          @foreach(['attendance_reviewed'=>'All three roll-call sessions reviewed','outpasses_reviewed'=>'Pending outpasses reviewed','incidents_reviewed'=>'Incidents and escalations reviewed','laundry_reviewed'=>'Laundry custody and resident acknowledgements reviewed','hygiene_checked'=>'Mess, washrooms and common-area hygiene checked'] as $key=>$label)
            <label class="tg-field" style="display:flex;align-items:center;gap:9px"><input type="checkbox" name="{{ $key }}" value="1" required style="width:auto"> {{ $label }}</label>
          @endforeach
        </div>
        <label class="tg-field"><span>Hygiene inspection evidence (areas checked, cleaning status, corrective action; required)</span><textarea name="hygiene_evidence" rows="3" minlength="20" maxlength="2000" required placeholder="Example: Kitchen, dining hall, washrooms and common corridors inspected; dining hall sanitised after lunch; washroom supplies replenished."></textarea></label>
        <label class="tg-field"><span>Exceptions, corrective action and responsible person (required when any exception remains)</span><textarea name="exceptions_and_actions" rows="4" maxlength="5000" placeholder="Example: Night roll call missing for 2 residents — Warden to reconcile before 9:00 AM."></textarea></label>
        <button class="tg-btn primary">Record and lock daily close</button>
      </form>
      @endif
    </div>
  </section>
  <section class="tg-section">
    <div class="tg-section-head"><div><h2>Recent daily closes</h2><p>Historical close snapshots are retained for audit.</p></div></div>
    <div class="tg-card" style="padding:16px;overflow:auto">
      <table class="tg-table" style="width:100%"><thead><tr><th>Date</th><th>Roll calls</th><th>Pending outpasses</th><th>Open incidents</th><th>Open maintenance</th><th>Laundry pending</th><th>Closed by</th><th>Closed at</th><th>Audit evidence</th></tr></thead><tbody>
      @forelse($closes as $close)
        <tr>
          <td>{{ $close->close_date }}</td><td>{{ $close->roll_call_recorded }}/{{ $close->roll_call_expected }}</td>
          <td>{{ $close->pending_outpasses }}</td><td>{{ $close->open_incidents }}</td><td>{{ $close->open_maintenance }}</td>
          <td>{{ $close->laundry_not_acknowledged }}</td><td>{{ $close->closer_name }}</td><td>{{ $close->closed_at }}</td>
          <td>
            <details>
              <summary class="tg-btn" style="cursor:pointer;white-space:nowrap">View evidence</summary>
              <div style="min-width:260px;max-width:520px;padding:12px 4px;white-space:normal">
                <strong>Hygiene inspection</strong>
                <p style="white-space:pre-wrap">{{ $close->hygiene_evidence ?: 'No hygiene evidence was recorded.' }}</p>
                <strong>Exceptions and corrective actions</strong>
                <p style="white-space:pre-wrap">{{ $close->exceptions_and_actions ?: 'No outstanding exceptions were recorded.' }}</p>
                <strong>Attestations</strong>
                <ul>
                  <li>Attendance reviewed: {{ $close->attendance_reviewed ? 'Yes' : 'No' }}</li>
                  <li>Outpasses reviewed: {{ $close->outpasses_reviewed ? 'Yes' : 'No' }}</li>
                  <li>Incidents reviewed: {{ $close->incidents_reviewed ? 'Yes' : 'No' }}</li>
                  <li>Laundry reviewed: {{ $close->laundry_reviewed ? 'Yes' : 'No' }}</li>
                  <li>Hygiene checked: {{ $close->hygiene_checked ? 'Yes' : 'No' }}</li>
                </ul>
              </div>
            </details>
          </td>
        </tr>
      @empty<tr><td colspan="9">No daily close has been recorded yet.</td></tr>@endforelse
      </tbody></table>
    </div>
  </section>
</div></div>
@endsection
