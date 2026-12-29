<div id="live-feed">
@if(($items ?? collect())->isNotEmpty())
  <section class="tg-live-ticker" aria-label="Live feed: Latest school updates">
    <span class="tg-live-ticker-label"><span class="tg-live-ticker-dot" aria-hidden="true"></span> LIVE</span>
    <div class="tg-live-ticker-window">
      <div class="tg-live-ticker-track">
        @foreach($items as $item)
          <a class="tg-live-ticker-item" id="live-feed-item-{{ $item->feed_key ?? $item->id }}" href="{{ $item->href }}" aria-label="{{ str_starts_with((string) ($item->feed_key ?? ''), 'event-') ? 'View event & media: ' . $item->title : $item->title }}" @if($item->is_external) target="_blank" rel="noopener noreferrer" @endif>
            <span class="tg-live-ticker-category">{{ ucfirst($item->category ?: 'Update') }}</span>
            <span class="tg-live-ticker-title">{{ $item->title }}</span>
            @if(!empty($item->excerpt))<span class="tg-live-ticker-excerpt" hidden>{{ $item->excerpt }}</span>@endif
            <span class="tg-live-ticker-time">{{ \Illuminate\Support\Carbon::parse($item->published_at)->diffForHumans() }}</span>
          </a>
          <span class="tg-live-ticker-separator" aria-hidden="true">◆</span>
        @endforeach
        @foreach($items as $item)
          <a class="tg-live-ticker-item" href="{{ $item->href }}" tabindex="-1" aria-hidden="true">
            <span class="tg-live-ticker-category">{{ ucfirst($item->category ?: 'Update') }}</span>
            <span class="tg-live-ticker-title">{{ $item->title }}</span>
            <span class="tg-live-ticker-time">{{ \Illuminate\Support\Carbon::parse($item->published_at)->diffForHumans() }}</span>
          </a>
          <span class="tg-live-ticker-separator" aria-hidden="true">◆</span>
        @endforeach
      </div>
    </div>
    <a class="tg-live-ticker-all" href="{{ $feedHome ?? route('tagore.dashboard') }}#live-feed" aria-label="Open all school updates">All updates <span aria-hidden="true">↗</span></a>
  </section>
@else
  <section class="tg-live-ticker tg-live-ticker-empty" aria-label="Live feed: School updates">
    <span class="tg-live-ticker-label"><span class="tg-live-ticker-dot" aria-hidden="true"></span> LIVE</span>
    <span class="tg-live-ticker-empty-text">School announcements, events and published social updates will appear here.</span>
  </section>
@endif
</div>
<style>
.tg-live-ticker{display:flex;align-items:center;gap:0;width:100%;min-width:0;height:46px;margin:0 0 18px;overflow:hidden;border:1px solid #e5eaf1;border-radius:11px;background:#fff;box-shadow:0 2px 8px rgba(25,42,70,.035)}
.tg-live-ticker-label{display:flex;flex:0 0 auto;align-items:center;gap:7px;height:100%;padding:0 14px;background:#172b4d;color:#fff;font-size:10px;font-weight:850;letter-spacing:.11em}
.tg-live-ticker-dot{width:7px;height:7px;border-radius:50%;background:#f36b6b;box-shadow:0 0 0 3px rgba(243,107,107,.18);animation:tgTickerPulse 1.6s infinite}
.tg-live-ticker-window{flex:1 1 auto;min-width:0;overflow:hidden}
.tg-live-ticker-track{display:flex;align-items:center;width:max-content;min-width:max-content;animation:tgTickerScroll 75s linear infinite}
.tg-live-ticker:hover .tg-live-ticker-track,.tg-live-ticker:focus-within .tg-live-ticker-track{animation-play-state:paused}
.tg-live-ticker-item{display:inline-flex;align-items:center;gap:8px;max-width:520px;padding:0 13px;color:#26364d;text-decoration:none;white-space:nowrap}
.tg-live-ticker-item:hover .tg-live-ticker-title{color:#315fda;text-decoration:underline}
.tg-live-ticker-category{color:#315fda;font-size:9px;font-weight:850;letter-spacing:.04em;text-transform:uppercase}
.tg-live-ticker-title{max-width:360px;overflow:hidden;color:#26364d;font-size:12px;font-weight:700;text-overflow:ellipsis}
.tg-live-ticker-time{color:#8793a4;font-size:10px}
.tg-live-ticker-separator{padding:0 8px;color:#c2cad5;font-size:8px}
.tg-live-ticker-all{display:flex;flex:0 0 auto;align-items:center;gap:6px;height:100%;padding:0 13px;border-left:1px solid #edf0f5;color:#315fda;font-size:10px;font-weight:800;text-decoration:none;white-space:nowrap}
.tg-live-ticker-empty-text{padding:0 14px;color:#718096;font-size:11px}
@keyframes tgTickerScroll{from{transform:translateX(0)}to{transform:translateX(-50%)}}
@keyframes tgTickerPulse{50%{opacity:.55;box-shadow:0 0 0 5px rgba(243,107,107,.08)}}
@media(prefers-reduced-motion:reduce){.tg-live-ticker-track,.tg-live-ticker-dot{animation:none!important}}
@media(max-width:760px){.tg-live-ticker{height:42px}.tg-live-ticker-label{padding:0 10px}.tg-live-ticker-all{padding:0 9px;font-size:9px}.tg-live-ticker-item{gap:6px;padding:0 9px}.tg-live-ticker-title{max-width:210px}.tg-live-ticker-time{display:none}}
</style>
