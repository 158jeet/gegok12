@extends('layouts.app')

@section('base-content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div><h1 class="h3 mb-1">Library circulation</h1><p class="text-muted mb-0">Barcode-ready catalogue, card validation, issue/return register and reservation queue.</p></div>
        <a class="btn btn-outline-secondary" href="{{ route('tagore.parity-workflows.index') }}">Library fines and finance workflows</a>
    </div>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <form method="GET" action="{{ route('tagore.library.index') }}" class="card card-body mb-3"><label class="form-label" for="library-search">Search title, author, ISBN or scan barcode</label><div class="d-flex gap-2"><input id="library-search" class="form-control" name="search" value="{{ $search }}" placeholder="Scan barcode or enter title / ISBN"><button class="btn btn-outline-primary">Search</button>@if($search !== '')<a class="btn btn-outline-secondary" href="{{ route('tagore.library.index') }}">Clear</a>@endif</div></form>
    @if($roles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','LIBRARIAN'])->isNotEmpty())
    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Issue a book</h2></div><div class="card-body">
        <form method="POST" action="{{ route('tagore.library.issue') }}" class="row g-3">@csrf
            <div class="col-md-3"><label class="form-label">Institution</label><select class="form-select" name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Book</label><select class="form-select" name="book_id" required>@foreach($books as $book)<option value="{{ $book->id }}">{{ $book->title }} · {{ $book->barcode ?: $book->book_code }} · {{ $book->availability }} available</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Borrower</label><select class="form-select" name="borrower_id" required>@foreach($borrowers as $borrower)<option value="{{ $borrower->id }}">{{ $borrower->name }} · #{{ $borrower->id }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Library card no.</label><input class="form-control" type="number" name="library_card_no" min="1" required></div>
            <div class="col-md-2"><label class="form-label">Due date</label><input class="form-control" type="date" name="due_date" min="{{ today()->toDateString() }}" value="{{ today()->addDays(14)->toDateString() }}" required></div>
            <div class="col-12"><button class="btn btn-primary">Validate card and issue</button></div>
        </form>
        <p class="small text-muted mt-2 mb-0">Account, card ownership, expiry, book limit, stock and reservation priority are checked before issue.</p>
    </div></section>
    @else
    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Reserve a book</h2></div><div class="card-body">
        <form method="POST" action="{{ route('tagore.library.reserve') }}" class="row g-3">@csrf
            <div class="col-md-3"><label class="form-label">Institution</label><select class="form-select" name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label">Book</label><select class="form-select" name="book_id" required>@foreach($books as $book)<option value="{{ $book->id }}">{{ $book->title }} · {{ $book->barcode ?: $book->book_code }} · {{ $book->availability }} available</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Reserve for</label><select class="form-select" name="borrower_id" required>@foreach($borrowers as $borrower)<option value="{{ $borrower->id }}">{{ $borrower->name }} · #{{ $borrower->id }}</option>@endforeach</select></div>
            <div class="col-md-2"><label class="form-label">Hold until</label><input class="form-control" type="date" name="reserved_until" min="{{ today()->toDateString() }}"></div>
            <div class="col-12"><button class="btn btn-primary">Join reservation queue</button></div>
        </form>
    </div></section>
    @endif

    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Physical catalogue</h2></div><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Title</th><th>Author</th><th>ISBN</th><th>Barcode / code</th><th class="text-end">Available</th></tr></thead>
        <tbody>@forelse($books as $book)<tr><td>{{ $book->title }}</td><td>{{ $book->author }}</td><td>{{ $book->isbn_number }}</td><td>{{ $book->barcode ?: $book->book_code }} @if($roles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','LIBRARIAN'])->isNotEmpty())<form method="POST" action="{{ route('tagore.library.books.barcode', $book->id) }}" class="d-flex gap-1 mt-1">@csrf @method('PATCH')<input class="form-control form-control-sm" name="barcode" maxlength="80" placeholder="Assign barcode" value="{{ $book->barcode }}"><button class="btn btn-sm btn-outline-secondary">Save</button></form>@endif</td><td class="text-end">{{ $book->availability }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted py-4">No catalogue books are mapped to these institutions.</td></tr>@endforelse</tbody>
    </table></div></section>

    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Loan register</h2></div><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Book</th><th>Borrower</th><th>Issue date</th><th>Due date</th><th>Return date</th><th>Status</th>@if($roles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','LIBRARIAN'])->isNotEmpty())<th></th>@endif</tr></thead>
        <tbody>@forelse($loans as $loan)<tr><td>{{ $loan->book_title }} <small class="text-muted d-block">{{ $loan->barcode ?: $loan->book_code_no }}</small></td><td>{{ $loan->borrower_name }}</td><td>{{ $loan->issue_date }}</td><td>{{ $loan->due_date ?: '—' }}</td><td>{{ $loan->return_date ?: '—' }}</td><td>{{ strtoupper($loan->status) }}</td>
            @if($roles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','LIBRARIAN'])->isNotEmpty())<td>@if($loan->status === 'pending')<form method="POST" action="{{ route('tagore.library.return', $loan->id) }}">@csrf @method('PATCH')<button class="btn btn-sm btn-outline-primary">Record return</button></form>@endif</td>@endif
        </tr>@empty<tr><td colspan="7" class="text-center text-muted py-4">No loan records in this scope.</td></tr>@endforelse</tbody>
    </table></div></section>

    <section class="card"><div class="card-header"><h2 class="h5 mb-0">Reservation queue</h2></div><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Book</th><th>Borrower</th><th>Hold until</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>@forelse($reservations as $reservation)<tr><td>{{ $reservation->book_title }} <small class="text-muted d-block">{{ $reservation->barcode }}</small></td><td>{{ $reservation->borrower_name }}</td><td>{{ $reservation->reserved_until ?: '—' }}</td><td>{{ strtoupper($reservation->status) }}</td><td>
            @if($reservation->status === 'ready' && $roles->intersect(['OWNER','ACCOUNTS','PRINCIPAL','COORDINATOR','LIBRARIAN'])->isNotEmpty())
                <form method="POST" action="{{ route('tagore.library.reservations.fulfill', $reservation->id) }}" class="d-flex flex-wrap gap-2">@csrf<input class="form-control form-control-sm" style="max-width:150px" type="number" name="library_card_no" placeholder="Card no." required><input class="form-control form-control-sm" style="max-width:160px" type="date" name="due_date" min="{{ today()->toDateString() }}" value="{{ today()->addDays(14)->toDateString() }}" required><button class="btn btn-sm btn-primary">Issue reserved copy</button></form>
            @elseif(in_array($reservation->status, ['queued','ready'], true) && (int)$reservation->user_id === (int)auth()->id())
                <form method="POST" action="{{ route('tagore.library.reservations.cancel', $reservation->id) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary">Cancel</button></form>
            @else — @endif
        </td></tr>@empty<tr><td colspan="5" class="text-center text-muted py-4">No reservations.</td></tr>@endforelse</tbody>
    </table></div></section>
</div>
@endsection
