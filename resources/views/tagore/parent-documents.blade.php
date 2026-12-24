@extends('tagore.layouts.app')

@section('content')
<main class="tg-page" style="max-width:1180px;margin:0 auto;padding:24px">
    <header class="tg-page-header" style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap">
        <div>
            <p class="tg-eyebrow">Family workspace</p>
            <h1>Documents for your children</h1>
            <p>Secure school records shared with your linked parent account.</p>
        </div>
        <a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Back to parent dashboard</a>
    </header>

    @if($documents->isEmpty())
        <section class="tg-card" style="padding:24px;margin-top:18px">
            <h2>No shared documents yet</h2>
            <p>Documents released by the school for your linked children will appear here.</p>
        </section>
    @else
        <section class="tg-card" style="margin-top:18px;overflow:hidden">
            <div style="padding:16px 20px;border-bottom:1px solid var(--tg-border,#e2e8f0)">
                <strong>{{ $documents->count() }} available {{ $documents->count() === 1 ? 'document' : 'documents' }}</strong>
                <span style="color:var(--tg-muted,#64748b)"> · {{ $children->count() }} linked {{ $children->count() === 1 ? 'child' : 'children' }}</span>
            </div>
            <div style="overflow-x:auto">
                <table class="tg-table" style="width:100%;min-width:620px">
                    <thead><tr><th>Document</th><th>Child</th><th>School</th><th>Type</th><th>Updated</th><th></th></tr></thead>
                    <tbody>
                    @foreach($documents as $document)
                        <tr>
                            <td><strong>{{ $document->title }}</strong><div class="tg-muted">Version {{ $document->version ?: 1 }}</div></td>
                            <td>{{ $document->student_name }}</td>
                            <td>{{ $document->institution }}</td>
                            <td>{{ str($document->document_type ?: 'Record')->replace('_',' ')->title() }}</td>
                            <td>{{ $document->updated_at ? \Illuminate\Support\Carbon::parse($document->updated_at)->format('d M Y') : '—' }}</td>
                            <td><a class="tg-btn tg-btn-sm" href="{{ route('tagore.students.documents.download', [$document->owner_id, $document->id]) }}">Download</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</main>
@endsection
