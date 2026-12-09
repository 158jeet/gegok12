@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261209-survey-analytics1' }}">
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>Tagore ERP</strong><span>Survey analytics</span></div></div><a class="tg-btn" href="{{ route('tagore.learning.index') }}">Back to Learning</a></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">Feedback intelligence</span><h1>{{ $survey->title }}</h1><p>Aggregated response analysis for this institution. Individual response identities and free-text answers are not exposed here.</p></div></section>
  <section class="tg-card" style="margin-top:16px"><div class="tg-analytics-grid">
    <div class="tg-analytics-tile"><span>Total responses</span><strong>{{ number_format($responses->count()) }}</strong></div>
    <div class="tg-analytics-tile"><span>Participants</span><strong>{{ $survey->anonymous ? 'Anonymous' : number_format($participants) }}</strong></div>
    <div class="tg-analytics-tile"><span>Last response</span><strong>{{ $responses->last()?->created_at ? \Illuminate\Support\Carbon::parse($responses->last()->created_at)->format('d M Y, h:i A') : '—' }}</strong></div>
  </div></section>
  @forelse($questionResults as $index=>$question)
    <section class="tg-card" style="margin-top:16px">
      <h2>{{ $index + 1 }}. {{ $question['label'] }}</h2>
      <p class="tg-section-note">{{ number_format($question['answered']) }} response(s) · {{ ucfirst($question['type']) }}</p>
      @if($question['is_text'])
        <p class="muted">Free-text answers are intentionally not displayed in this aggregated report.</p>
      @elseif(count($question['distribution']))
        @php($distributionTotal = max(1, array_sum($question['distribution'])))
        <div class="tg-table-wrap"><table><thead><tr><th>Answer</th><th>Responses</th><th>Share of selections</th></tr></thead><tbody>
          @foreach($question['distribution'] as $answer=>$count)
            <tr><td>{{ $answer }}</td><td>{{ number_format($count) }}</td><td>{{ number_format(($count / $distributionTotal) * 100, 1) }}%</td></tr>
          @endforeach
        </tbody></table></div>
      @else
        <p class="muted">No aggregate choices recorded for this question.</p>
      @endif
    </section>
  @empty
    <section class="tg-card" style="margin-top:16px"><p>No questions were configured for this survey.</p></section>
  @endforelse
</div></div>
@endsection
