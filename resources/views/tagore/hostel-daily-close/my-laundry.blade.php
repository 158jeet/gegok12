@extends('layouts.app')
@section('base-content')
<div class="tg-app"><div class="tg-shell">
  <section class="tg-hero"><div><span class="tg-eyebrow">Student services · laundry custody</span><h1>My hostel laundry</h1><p>Review laundry tickets and acknowledge each return after you have physically received the items.</p></div></section>
  @if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
  <section class="tg-section"><div class="tg-card" style="padding:16px;overflow:auto">
    <table class="tg-table" style="width:100%"><thead><tr><th>Ticket</th><th>Institution</th><th>Items</th><th>Status</th><th>Returned</th><th>Handover</th></tr></thead><tbody>
    @forelse($tickets as $ticket)
      <tr>
        <td>{{ $ticket->ticket_no }}</td><td>{{ $ticket->institution_name }}</td><td>{{ $ticket->items_summary }} ({{ $ticket->item_count }})</td>
        <td>{{ ucfirst($ticket->status) }}</td><td>{{ $ticket->returned_at ?? '—' }}</td>
        <td>
          @if($ticket->resident_acknowledged_at)
            <span class="tg-status success">Acknowledged {{ $ticket->resident_acknowledged_at }}</span>
          @elseif($ticket->status === 'returned')
            <form method="POST" action="{{ route('tagore.hostel.laundry.acknowledge', $ticket->id) }}" onsubmit="return confirm('Confirm that you physically received the laundry items listed on this ticket?')">
              @csrf<button class="tg-btn primary" type="submit">Acknowledge receipt</button>
            </form>
          @else
            <span class="tg-status warning">Awaiting return</span>
          @endif
        </td>
      </tr>
    @empty<tr><td colspan="6">No hostel laundry tickets are linked to this student account.</td></tr>@endforelse
    </tbody></table>
  </div></section>
</div></div>
@endsection
