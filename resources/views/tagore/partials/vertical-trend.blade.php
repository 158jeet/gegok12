@php
    $chartItems = collect($items ?? []);
    $chartPeak = (float) ($chartItems->max($valueKey) ?? 0);
    $chartPeriod = (int) ($period ?? 7);
@endphp
@if($chartItems->isNotEmpty() && $chartPeak > 0)
  <div class="tg-vertical-chart" role="img" aria-label="{{ $title }} chart for the last {{ $chartPeriod }} days">
    @foreach($chartItems as $point)
      @php
        $chartValue = (float) data_get($point, $valueKey, 0);
        $chartHeight = $chartPeak > 0 ? max(2, min(100, ($chartValue / $chartPeak) * 100)) : 0;
        $chartDate = \Carbon\Carbon::parse($point->day);
        $chartLabel = $chartPeriod <= 7 ? $chartDate->format('D') : ($chartPeriod <= 30 ? $chartDate->format('d') : $chartDate->format('d M'));
        $chartDisplay = $kind === 'currency' ? '₹'.number_format($chartValue, 0) : ($kind === 'percent' ? number_format($chartValue, 1).'%' : number_format($chartValue));
      @endphp
      <div class="tg-vertical-chart-column" title="{{ $chartDate->format('d M Y') }} · {{ $chartDisplay }}">
        @if($chartPeriod <= 7)<span class="tg-vertical-chart-value">{{ $chartDisplay }}</span>@else<span class="tg-vertical-chart-value">&nbsp;</span>@endif
        <span class="tg-vertical-chart-track"><span class="tg-vertical-chart-bar" style="height:{{ $chartHeight }}%"></span></span>
        <span class="tg-vertical-chart-label">{{ $chartLabel }}</span>
      </div>
    @endforeach
  </div>
@else
  <div class="tg-vertical-chart-empty">No recorded activity in this period yet.</div>
@endif
