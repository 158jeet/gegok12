<section class="tg-live-feed" id="live-feed" aria-label="Live school feed">
  <div class="tg-live-feed-head">
    <div><span class="tg-live-feed-eyebrow">Campus stories & updates</span><h2>Live feed</h2><p>School events, functions, announcements and posts shared by your institution.</p></div>
    <a href="{{ $feedHome ?? route('tagore.dashboard') }}#live-feed" class="tg-live-feed-all">View all updates <span aria-hidden="true">→</span></a>
  </div>
  @if(($items ?? collect())->isNotEmpty())
    <div class="tg-live-feed-list">
      @foreach($items as $item)
        <a class="tg-live-feed-item" id="live-feed-item-{{ $item->feed_key ?? $item->id }}" href="{{ $item->href }}" @if($item->is_external) target="_blank" rel="noopener noreferrer" @endif>
          @if($item->media_url)
            <span class="tg-live-feed-media"><img src="{{ $item->media_url }}" alt="" loading="lazy"></span>
          @else
            <span class="tg-live-feed-icon" aria-hidden="true">✦</span>
          @endif
          <span class="tg-live-feed-copy">
            <span class="tg-live-feed-meta">{{ ucfirst($item->category ?: 'Update') }} · {{ $item->source_label }} · {{ \Illuminate\Support\Carbon::parse($item->published_at)->diffForHumans() }}</span>
            <strong>{{ $item->title }}</strong>
            @if($item->excerpt !== '')<span class="tg-live-feed-excerpt">{{ $item->excerpt }}</span>@endif
            <span class="tg-live-feed-open">{{ $item->is_external ? 'View original post' : (($item->feed_key ?? '') && str_starts_with($item->feed_key, 'social-') ? 'View published update' : 'View event & media') }} <span aria-hidden="true">↗</span></span>
          </span>
        </a>
      @endforeach
    </div>
  @else
    <div class="tg-live-feed-empty"><strong>No updates published yet</strong><span>Published announcements, school events, and social updates will appear here.</span></div>
  @endif
</section>
<style>
.tg-live-feed{margin:18px 0 22px;padding:18px;background:#fff;border:1px solid #e5eaf1;border-radius:16px;box-shadow:0 5px 18px rgba(25,42,70,.045)}
.tg-live-feed-head{display:flex;justify-content:space-between;align-items:flex-end;gap:14px;margin-bottom:13px}
.tg-live-feed-eyebrow{display:block;color:#64748b;font-size:10px;font-weight:800;letter-spacing:.1em;text-transform:uppercase}
.tg-live-feed-head h2{margin:3px 0;font-size:20px;letter-spacing:-.03em;color:#17243a}
.tg-live-feed-head p{margin:0;color:#718096;font-size:12px}
.tg-live-feed-all{font-size:12px;font-weight:750;color:#315fda;text-decoration:none;white-space:nowrap}
.tg-live-feed-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.tg-live-feed-item{display:flex;gap:12px;min-width:0;padding:11px;border:1px solid #edf0f5;border-radius:12px;color:inherit;text-decoration:none;transition:border-color .15s,transform .15s}
.tg-live-feed-item:hover{border-color:#b9c9ed;transform:translateY(-1px)}
.tg-live-feed-media,.tg-live-feed-icon{flex:0 0 76px;width:76px;height:76px;border-radius:9px;overflow:hidden;background:#f1f5f9;display:grid;place-items:center}
.tg-live-feed-media img{width:100%;height:100%;object-fit:cover}
.tg-live-feed-icon{font-size:25px;color:#315fda;background:#eef3ff}
.tg-live-feed-copy{display:flex;flex-direction:column;align-items:flex-start;min-width:0;gap:4px}
.tg-live-feed-meta{color:#7b8798;font-size:10px;font-weight:700}
.tg-live-feed-copy strong{color:#17243a;font-size:14px;line-height:1.3}
.tg-live-feed-excerpt{color:#64748b;font-size:11px;line-height:1.45}
.tg-live-feed-open{margin-top:auto;color:#315fda;font-size:11px;font-weight:800}
.tg-live-feed-empty{display:flex;flex-direction:column;gap:4px;padding:18px;border:1px dashed #d9e1ec;border-radius:12px;color:#64748b;font-size:12px}
.tg-live-feed-empty strong{color:#17243a;font-size:13px}
@media(max-width:700px){.tg-live-feed{padding:14px}.tg-live-feed-head{align-items:flex-start;flex-direction:column}.tg-live-feed-list{grid-template-columns:1fr}.tg-live-feed-media,.tg-live-feed-icon{flex-basis:64px;width:64px;height:64px}}
</style>
