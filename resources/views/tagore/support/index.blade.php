@extends('layouts.app')

@section('title', 'Support desk · Tagore ERP')

@section('base-content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <p class="text-uppercase small fw-semibold text-muted mb-1">Group support</p>
            <h1 class="h3 mb-1">Support desk</h1>
            <p class="text-muted mb-0">Track staff requests, ownership, response times and institution-level service issues.</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('tagore.dashboard') }}">ERP home</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="row g-3 mb-4" aria-label="Support ticket summary">
        @foreach([['Open / in progress', $summary['open']], ['Waiting', $summary['waiting']], ['SLA overdue', $summary['overdue']], ['Closed', $summary['closed']]] as [$label, $value])
            <div class="col-6 col-xl-3">
                <div class="card h-100 shadow-sm"><div class="card-body">
                    <div class="small text-muted">{{ $label }}</div>
                    <div class="display-6 fw-semibold">{{ number_format($value) }}</div>
                </div></div>
            </div>
        @endforeach
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white"><h2 class="h5 mb-0">Create a support ticket</h2></div>
        <div class="card-body">
            <form method="POST" action="{{ route('tagore.support.store') }}" class="row g-3">
                @csrf
                <div class="col-md-4">
                    <label class="form-label" for="support-institution">Institution</label>
                    <select class="form-select" id="support-institution" name="institution_id" required>
                        @foreach($institutions as $institution)
                            <option value="{{ $institution->id }}" @selected(old('institution_id') == $institution->id)>{{ $institution->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="support-subject">Subject</label>
                    <input class="form-control" id="support-subject" name="subject" maxlength="190" required value="{{ old('subject') }}" placeholder="Briefly describe the issue">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="support-category">Category</label>
                    <select class="form-select" id="support-category" name="category" required>
                        @foreach(['general' => 'General', 'technical' => 'Technical', 'fees' => 'Fees / accounts', 'admissions' => 'Admissions', 'hr' => 'HR / payroll', 'transport' => 'Transport', 'hostel' => 'Hostel', 'website' => 'Website', 'security' => 'Security'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', 'general') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="support-priority">Priority</label>
                    <select class="form-select" id="support-priority" name="priority" required>
                        @foreach(['low' => 'Low · 5 days', 'normal' => 'Normal · 3 days', 'high' => 'High · 24 hours', 'urgent' => 'Urgent · 4 hours'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('priority', 'normal') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="support-description">Description</label>
                    <textarea class="form-control" id="support-description" name="description" rows="4" maxlength="10000" required placeholder="Include the affected module, steps to reproduce and the impact. Do not include passwords or OTPs.">{{ old('description') }}</textarea>
                </div>
                <div class="col-12"><button class="btn btn-primary" type="submit">Create ticket</button></div>
            </form>
        </div>
    </div>

    <div class="d-flex align-items-center justify-content-between mb-3">
        <div><h2 class="h4 mb-1">{{ $canManage ? 'Institution support queue' : 'My support requests' }}</h2><p class="text-muted mb-0">Showing the latest {{ $tickets->count() }} tickets visible to your role.</p></div>
        @if($isOwner)<span class="badge text-bg-primary">Owner · Group-wide</span>@elseif($canManage)<span class="badge text-bg-secondary">Institution manager</span>@endif
    </div>

    @forelse($tickets as $ticket)
        @php
            $isOverdue = $ticket->status !== 'closed' && $ticket->sla_due_at && now()->gt($ticket->sla_due_at);
            $ticketReplies = $replies->get($ticket->id, collect());
        @endphp
        <article class="card shadow-sm mb-3" id="ticket-{{ $ticket->id }}">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <div class="small text-muted">{{ $ticket->ticket_number }} · {{ $ticket->institution_name ?: 'Group-wide' }} · {{ ucfirst($ticket->category) }}</div>
                    <h3 class="h5 mb-1">{{ $ticket->subject }}</h3>
                    <div class="small text-muted">Opened by {{ $ticket->requester_name }} · {{ \Carbon\Carbon::parse($ticket->created_at)->format('d M Y, h:i A') }}</div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge {{ $ticket->priority === 'urgent' ? 'text-bg-danger' : ($ticket->priority === 'high' ? 'text-bg-warning' : 'text-bg-secondary') }}">{{ ucfirst($ticket->priority) }}</span>
                    <span class="badge {{ $ticket->status === 'closed' ? 'text-bg-success' : ($ticket->status === 'waiting' ? 'text-bg-warning' : 'text-bg-primary') }}">{{ str_replace('_', ' ', ucfirst($ticket->status)) }}</span>
                    @if($isOverdue)<span class="badge text-bg-danger">SLA overdue</span>@endif
                </div>
            </div>
            <div class="card-body">
                <p class="mb-3" style="white-space:pre-wrap">{{ $ticket->description }}</p>
                <div class="small text-muted mb-3">Assigned to: {{ $ticket->assignee_name ?: 'Unassigned' }} · SLA target: {{ $ticket->sla_due_at ? \Carbon\Carbon::parse($ticket->sla_due_at)->format('d M Y, h:i A') : 'Not set' }}</div>

                @if($ticketReplies->isNotEmpty())
                    <div class="border rounded p-3 mb-3">
                        <h4 class="h6">Conversation</h4>
                        @foreach($ticketReplies as $reply)
                            <div class="py-2 border-top {{ $reply->is_internal ? 'bg-light px-2' : '' }}">
                                <div class="small text-muted">{{ $reply->author_name ?: 'Former user' }} · {{ $reply->created_at ? \Carbon\Carbon::parse($reply->created_at)->format('d M, h:i A') : '' }} @if($reply->is_internal)<strong>· Internal note</strong>@endif</div>
                                <div style="white-space:pre-wrap">{{ $reply->body }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('tagore.support.reply', $ticket->id) }}" class="row g-2 mb-3">
                    @csrf
                    <div class="col-12"><label class="form-label" for="reply-{{ $ticket->id }}">Reply / update</label><textarea class="form-control" id="reply-{{ $ticket->id }}" name="body" rows="2" maxlength="5000" required placeholder="Add a helpful update or request more information"></textarea></div>
                    @if($canManage)<div class="col-auto"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_internal" value="1"><span class="form-check-label">Internal note (not visible to requester)</span></label></div>@endif
                    <div class="col-12"><button class="btn btn-sm btn-outline-primary" type="submit">Add reply</button></div>
                </form>

                @if($canManage)
                    <form method="POST" action="{{ route('tagore.support.update', $ticket->id) }}" class="row g-2 align-items-end border-top pt-3">
                        @csrf @method('PATCH')
                        <div class="col-sm-3"><label class="form-label" for="status-{{ $ticket->id }}">Status</label><select class="form-select form-select-sm" id="status-{{ $ticket->id }}" name="status">@foreach(['open','in_progress','waiting','closed'] as $status)<option value="{{ $status }}" @selected($ticket->status === $status)>{{ str_replace('_',' ',ucfirst($status)) }}</option>@endforeach</select></div>
                        <div class="col-sm-3"><label class="form-label" for="priority-{{ $ticket->id }}">Priority</label><select class="form-select form-select-sm" id="priority-{{ $ticket->id }}" name="priority">@foreach(['low','normal','high','urgent'] as $priority)<option value="{{ $priority }}" @selected($ticket->priority === $priority)>{{ ucfirst($priority) }}</option>@endforeach</select></div>
                        <div class="col-sm-3"><label class="form-label" for="assignee-{{ $ticket->id }}">Assignee</label><select class="form-select form-select-sm" id="assignee-{{ $ticket->id }}" name="assignee_id"><option value="">Unassigned</option>@foreach($assignees->where('institution_id', $ticket->institution_id) as $assignee)<option value="{{ $assignee->id }}" @selected((int) $ticket->assignee_id === (int) $assignee->id)>{{ $assignee->name }}</option>@endforeach</select></div>
                        <div class="col-sm-3"><button class="btn btn-sm btn-primary w-100" type="submit">Update ticket</button></div>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <div class="card"><div class="card-body text-center py-5"><h3 class="h5">No support tickets yet</h3><p class="text-muted mb-0">Create a ticket above when an issue needs ownership and follow-up.</p></div></div>
    @endforelse
</div>
@endsection
