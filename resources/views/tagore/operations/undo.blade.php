@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261220-undo-center' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar">
    <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none"><img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions"><div><strong>Tagore ERP</strong><span>Operations Undo Center</span></div></a>
    <a class="tg-btn" href="{{ route('tagore.operations.index') }}">Operations</a>
    <a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a>
  </header>
  @if(session('success'))<div class="tg-alert success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
  <section class="tg-hero"><div><span class="tg-eyebrow">Owner governance</span><h1>Operations Undo Center</h1><p>Reverse supported Operations Hub record changes from their recorded audit snapshots. This does not reverse student, fee, payroll or academic workflows. Newer edits must be reversed first.</p></div></section>
  <section class="tg-card">
    <div class="tg-section-head"><div><h2>Recent operations changes</h2><p>Only the latest 100 audited Operations Hub changes are shown. Each change can be reversed once.</p></div><span class="tg-status success">Owner only</span></div>
    <div class="tg-table-wrap"><table><thead><tr><th>When</th><th>Module</th><th>Action</th><th>Record</th><th>Changed by</th><th>Reversal</th></tr></thead><tbody>
    @forelse($events as $event)
      <tr>
        <td>{{ $event->created_at }}</td><td>{{ ucwords(str_replace(['-','_'],' ',$event->module)) }}</td>
        <td>{{ ucwords(strtolower(str_replace('OPERATIONS_','',str_replace('_',' ',$event->action)))) }}</td>
        <td>#{{ $event->entity_id }}</td><td>{{ $event->actor_name ?: 'System' }}</td>
        <td>
          @if($event->undone)
            <span class="tg-status">Already undone</span>
          @else
            <form method="POST" action="{{ route('tagore.operations.undo',$event->id) }}" onsubmit="return confirm('Reverse this operation? The action will be recorded in the audit trail.')">
              @csrf<button class="tg-btn danger" type="submit">Undo change</button>
            </form>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="6">No audited Operations Hub changes found.</td></tr>
    @endforelse
    </tbody></table></div>
  </section>
  <section class="tg-card"><h2>Safety rules</h2><ul><li>Only the Owner can use this screen.</li><li>A change is reversible only if no newer Operations Hub change exists for that record.</li><li>Deleted records are restored only when their original ID is still available.</li><li>Every reversal creates a separate audit event; the original history is retained.</li><li>Only generic Operations Hub records are supported here; other ERP modules retain their own correction and approval workflows.</li></ul></section>
</div></div>
@endsection
