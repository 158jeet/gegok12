@extends('layouts.app')
@section('base-content')
@php
    $requestedMonth = (string) request()->query('month', now()->format('Y-m'));
    try {
        $calendarMonth = preg_match('/^\d{4}-\d{2}$/', $requestedMonth)
            ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $requestedMonth)->startOfMonth()
            : now()->startOfMonth();
    } catch (\Throwable $exception) {
        $calendarMonth = now()->startOfMonth();
    }
    $requestedDate = (string) request()->query('date', today()->toDateString());
    try {
        $selectedDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate)
            ? \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $requestedDate)
            : today();
    } catch (\Throwable $exception) {
        $selectedDate = today();
    }
    if ($selectedDate->format('Y-m') !== $calendarMonth->format('Y-m')) {
        $selectedDate = $calendarMonth->copy();
    }
    $gridStart = $calendarMonth->copy()->startOfWeek(\Carbon\Carbon::SUNDAY);
    $gridEnd = $calendarMonth->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SATURDAY);
    $calendarDays = collect();
    for ($cursor = $gridStart->copy(); $cursor->lte($gridEnd); $cursor->addDay()) {
        $date = $cursor->toDateString();
        $dayEvents = $events->filter(function ($event) use ($date) {
            if (!$event->start_date) return false;
            $start = \Carbon\Carbon::parse($event->start_date)->toDateString();
            $end = $event->end_date ? \Carbon\Carbon::parse($event->end_date)->toDateString() : $start;
            return $date >= $start && $date <= $end;
        })->values();
        $calendarDays->push((object) [
            'date' => $cursor->copy(),
            'in_month' => $cursor->month === $calendarMonth->month,
            'is_today' => $date === today()->toDateString(),
            'is_selected' => $date === $selectedDate->toDateString(),
            'events' => $dayEvents,
        ]);
    }
    $selectedEvents = $events->filter(function ($event) use ($selectedDate) {
        if (!$event->start_date) return false;
        $date = $selectedDate->toDateString();
        $start = \Carbon\Carbon::parse($event->start_date)->toDateString();
        $end = $event->end_date ? \Carbon\Carbon::parse($event->end_date)->toDateString() : $start;
        return $date >= $start && $date <= $end;
    })->values();
    $previousMonth = $calendarMonth->copy()->subMonth()->format('Y-m');
    $nextMonth = $calendarMonth->copy()->addMonth()->format('Y-m');
@endphp
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261225-parent-calendar2' }}">
<style>
.parent-calendar-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}
.parent-calendar-month{display:flex;align-items:center;gap:12px}
.parent-calendar-month h2{margin:0;min-width:160px;text-align:center;font-size:20px}
.parent-calendar-scroll{max-width:100%;overflow-x:auto;overscroll-behavior-x:contain}.parent-calendar-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));min-width:760px;border-top:1px solid var(--tg-line);border-left:1px solid var(--tg-line);border-radius:12px;overflow:hidden}
.parent-calendar-weekday{padding:10px 8px;background:#f5f7fb;color:#68778e;font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;text-align:center;border-right:1px solid var(--tg-line);border-bottom:1px solid var(--tg-line)}
.parent-calendar-day{min-height:112px;padding:8px;background:#fff;border-right:1px solid var(--tg-line);border-bottom:1px solid var(--tg-line);min-width:0}
.parent-calendar-day.outside{background:#f8fafc;color:#9aa5b5}
.parent-calendar-day.today{box-shadow:inset 0 0 0 2px #3b6fe0}
.parent-calendar-day.selected{background:#f0f5ff}
.parent-calendar-day-number{display:inline-grid;place-items:center;min-width:27px;height:27px;padding:0 6px;border-radius:99px;text-decoration:none;color:inherit;font-size:12px;font-weight:800}
.parent-calendar-day.selected .parent-calendar-day-number{background:#315fda;color:#fff}
.parent-calendar-event{display:block;margin-top:5px;padding:4px 6px;border-radius:6px;background:#e9f0ff;color:#234b9e;text-decoration:none;font-size:10px;line-height:1.3;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.parent-calendar-more{display:block;margin-top:4px;color:var(--tg-muted);font-size:10px}
.parent-calendar-selected{margin-top:16px;padding-top:14px;border-top:1px solid var(--tg-line)}
.parent-calendar-event-row{display:flex;justify-content:space-between;gap:14px;align-items:flex-start;padding:12px 0;border-bottom:1px solid var(--tg-line)}
.parent-calendar-event-row:last-child{border-bottom:0}
.parent-calendar-event-row h3{margin:0 0 4px;font-size:13px}
.parent-calendar-event-row p{margin:0;color:var(--tg-muted);font-size:11px;line-height:1.5}
.parent-calendar-list[hidden],.parent-calendar-month-view[hidden]{display:none!important}
@media(max-width:760px){.parent-calendar-day{min-height:88px;padding:6px}.parent-calendar-event{font-size:9px;padding:3px 4px}.parent-calendar-month h2{font-size:16px;min-width:130px}}
</style>
<div class="tg-app"><div class="tg-shell">
  <header class="tg-topbar"><div class="tg-brand"><div><strong>Tagore Group</strong><span>Family calendar</span></div></div><div class="tg-actions"><a class="tg-btn" href="{{ route('tagore.parent.dashboard') }}">Parent home</a><a class="tg-btn primary" href="{{ route('tagore.parent.calendar') }}">Refresh</a></div></header>
  <section class="tg-hero"><div><span class="tg-eyebrow">Academics &amp; school life</span><h1>School calendar &amp; events</h1><p>Published school-wide events and class events for your linked children.</p></div></section>
  <section class="tg-card" aria-label="Student activity calendar">
    <div class="parent-calendar-toolbar">
      <div class="parent-calendar-month">
        <a class="tg-btn" aria-label="Previous month" href="{{ route('tagore.parent.calendar',['month'=>$previousMonth,'date'=>$calendarMonth->copy()->subMonth()->startOfMonth()->toDateString()]) }}">‹</a>
        <h2>{{ $calendarMonth->format('F Y') }}</h2>
        <a class="tg-btn" aria-label="Next month" href="{{ route('tagore.parent.calendar',['month'=>$nextMonth,'date'=>$calendarMonth->copy()->addMonth()->startOfMonth()->toDateString()]) }}">›</a>
        <a class="tg-btn" href="{{ route('tagore.parent.calendar',['month'=>today()->format('Y-m'),'date'=>today()->toDateString()]) }}">Today</a>
      </div>
      <div class="tg-actions" role="group" aria-label="Calendar display">
        <button type="button" class="tg-btn primary" data-calendar-view="month" aria-pressed="true">Month</button>
        <button type="button" class="tg-btn" data-calendar-view="list" aria-pressed="false">List</button>
      </div>
    </div>
    <div class="parent-calendar-month-view" data-calendar-month-view>
      <div class="parent-calendar-scroll"><div class="parent-calendar-grid">
        @foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $weekday)<div class="parent-calendar-weekday">{{ $weekday }}</div>@endforeach
        @foreach($calendarDays as $day)
          <div class="parent-calendar-day {{ $day->in_month ? '' : 'outside' }} {{ $day->is_today ? 'today' : '' }} {{ $day->is_selected ? 'selected' : '' }}">
            <a class="parent-calendar-day-number" href="{{ route('tagore.parent.calendar',['month'=>$calendarMonth->format('Y-m'),'date'=>$day->date->toDateString()]) }}" aria-label="Show events for {{ $day->date->format('d F Y') }}">{{ $day->date->day }}</a>
            @foreach($day->events->take(2) as $event)
              <a class="parent-calendar-event" href="{{ route('tagore.parent.calendar',['month'=>$calendarMonth->format('Y-m'),'date'=>$day->date->toDateString()]) }}" title="{{ $event->title }}">{{ $event->title }}</a>
            @endforeach
            @if($day->events->count()>2)<span class="parent-calendar-more">+{{ $day->events->count()-2 }} more</span>@endif
          </div>
        @endforeach
      </div></div>
      <div class="parent-calendar-selected">
        <div class="tg-section-head"><div><h2>Events for {{ $selectedDate->format('d M Y') }}</h2><p>{{ $selectedEvents->count() }} event(s) for the selected date</p></div></div>
        @forelse($selectedEvents as $event)
          <article class="parent-calendar-event-row">
            <div><h3>{{ $event->title }}</h3><p>{{ $event->institution }} · {{ ucfirst($event->category ?: 'General') }} · {{ $event->location ?: 'Location to be announced' }}</p>@if($event->description)<p>{{ \Illuminate\Support\Str::limit(strip_tags($event->description),180) }}</p>@endif</div>
            <span class="tg-status">{{ $event->select_type === 'class' ? 'Class event' : 'School-wide' }}</span>
          </article>
        @empty
          <div class="tg-empty"><strong>No events for selected date.</strong><span>Choose another highlighted day or browse the event list.</span></div>
        @endforelse
      </div>
    </div>
    <div class="parent-calendar-list" data-calendar-list hidden>
      <div class="tg-section-head"><div><h2>All published events</h2><p>{{ $events->count() }} event(s) across your children's schools</p></div></div>
      @if($events->isEmpty())
        <div class="tg-empty"><strong>No published events yet</strong><span>School and class events will appear here when published by the institution.</span></div>
      @else
        <div class="tg-table-wrap"><table class="tg-table"><thead><tr><th>Event</th><th>School</th><th>Date</th><th>Category</th><th>Location</th><th>Audience</th></tr></thead><tbody>
        @foreach($events as $event)
          <tr id="event-{{ $event->id }}"><td><strong>{{ $event->title }}</strong>@if($event->description)<small>{{ \Illuminate\Support\Str::limit(strip_tags($event->description),180) }}</small>@endif</td><td>{{ $event->institution }}</td><td>{{ $event->start_date ? \Carbon\Carbon::parse($event->start_date)->format('d M Y, h:i A') : 'Date to be announced' }}@if($event->end_date)<small>Until {{ \Carbon\Carbon::parse($event->end_date)->format('d M Y, h:i A') }}</small>@endif</td><td>{{ ucfirst($event->category ?: 'General') }}</td><td>{{ $event->location ?: '—' }}</td><td>{{ $event->select_type === 'class' ? 'Your child\'s class' : 'School-wide' }}</td></tr>
          @if($event->photos->isNotEmpty())
            <tr><td colspan="6"><div style="display:flex;flex-wrap:wrap;gap:12px">@foreach($event->photos as $photo)<figure style="margin:0;max-width:180px"><img src="{{ \Illuminate\Support\Facades\Storage::url($photo->path) }}" alt="{{ $event->title }}" loading="lazy" style="width:180px;height:120px;object-fit:cover;border-radius:10px"><figcaption><small>{{ $event->title }}</small></figcaption></figure>@endforeach</div></td></tr>
          @endif
        @endforeach
        </tbody></table></div>
      @endif
    </div>
  </section>
</div></div>
<script>
document.querySelectorAll('[data-calendar-view]').forEach(button => {
  button.addEventListener('click', () => {
    const showList = button.dataset.calendarView === 'list';
    document.querySelector('[data-calendar-month-view]')?.toggleAttribute('hidden', showList);
    document.querySelector('[data-calendar-list]')?.toggleAttribute('hidden', !showList);
    document.querySelectorAll('[data-calendar-view]').forEach(item => {
      const active = item === button;
      item.classList.toggle('primary', active);
      item.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
  });
});
</script>
@endsection
