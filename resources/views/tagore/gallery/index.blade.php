<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Events & Gallery | Tagore ERP</title>
  <link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261219-gallery1' }}">
  <link rel="stylesheet" href="{{ asset('css/erp-design-system.css') . '?v=20261217-sidebar1' }}">
  <style>
    .tg-gallery{max-width:1480px;margin:auto;padding:0 28px 60px}
    .tg-gallery-events{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:14px}
    .tg-gallery-event{min-width:0;border:1px solid #e7edf4;border-radius:14px;padding:16px;background:#fff}
    .tg-gallery-event h3{margin:0 0 5px;font-size:16px}
    .tg-gallery-event p{margin:4px 0;color:#64748b;font-size:12px}
    .tg-gallery-upload{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px}
    .tg-gallery-upload input{min-width:0;max-width:100%}
    .tg-gallery-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-top:14px}
    .tg-gallery-image{min-width:0;border:1px solid #e7edf4;border-radius:14px;overflow:hidden;background:#fff}
    .tg-gallery-image img{display:block;width:100%;height:190px;object-fit:cover;background:#f1f5f9}
    .tg-gallery-image-info{padding:11px}
    .tg-gallery-image-info strong{display:block;font-size:13px;overflow-wrap:anywhere}
    .tg-gallery-image-info span{display:block;color:#64748b;font-size:11px;margin-top:4px}
    @media(max-width:1000px){.tg-gallery-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
    @media(max-width:700px){.tg-gallery{padding:0 14px 40px}.tg-gallery-events{grid-template-columns:1fr}.tg-gallery-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.tg-gallery-image img{height:140px}}
    @media(max-width:420px){.tg-gallery-grid{grid-template-columns:1fr}}
  </style>
</head>
<body class="tg-app tg-standalone-module">
<div class="tg-standalone-sidebar">@include('tagore.partials.workspace-sidebar')</div>
<div class="tg-gallery">
  <header class="tg-topbar">
    <a class="tg-brand" href="{{ route('tagore.dashboard') }}" style="text-decoration:none">
      <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions">
      <div><strong>Tagore ERP</strong><span>Events & Gallery</span></div>
    </a>
    <a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a>
  </header>

  @if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif

  <section class="tg-hero">
    <div><span class="tg-eyebrow">Campus life</span><h1>Events & Gallery</h1><p>{{ $canManageGallery ? 'Manage school event photographs and keep a shared, institution-scoped visual record of campus activities.' : 'Browse school events and photographs from your authorised institution.' }}</p></div>
  </section>

  <section class="tg-card">
    <div class="tg-section-head"><div><h2>{{ $canManageGallery ? "Event photo uploads" : "School events" }}</h2><p>{{ $canManageGallery ? "Choose an existing school event and upload up to 20 JPG, PNG or WebP images (5 MB each)." : "Published and scheduled campus events for your institution." }}</p></div><span class="tg-status success">{{ $events->count() }} events</span></div>
    <div class="tg-gallery-events">
      @forelse($events as $event)
        <article class="tg-gallery-event" id="event-{{ $event->id }}">
          <h3>{{ $event->title }}</h3>
          <p>{{ ucfirst($event->category ?: 'School event') }} · {{ $event->start_date ? \Carbon\Carbon::parse($event->start_date)->format('d M Y') : 'Date not set' }}</p>
          <p>{{ $event->location ?: 'Campus location not specified' }}</p>
          @if($canManageGallery)

            <form class="tg-gallery-upload" method="POST" action="{{ route('tagore.gallery.events.social-link',$event->id) }}" style="margin-top:12px">
              @csrf @method('PATCH')
              <label style="flex:1 1 260px;min-width:0;color:#64748b;font-size:11px;font-weight:700">Original social post URL
                <input type="url" name="social_url" value="{{ old('social_url', $event->url) }}" placeholder="https://instagram.com/p/… or Facebook / YouTube link" maxlength="2048" style="display:block;width:100%;margin-top:5px;padding:9px;border:1px solid #dce4ee;border-radius:8px;color:#17243a" aria-label="Original social post URL for {{ $event->title }}">
              </label>
              <button class="tg-btn" type="submit">Save post link</button>
            </form>
            <form class="tg-gallery-upload" method="POST" enctype="multipart/form-data" action="{{ route('tagore.gallery.events.upload',$event->id) }}">
              @csrf
              <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required aria-label="Photos for {{ $event->title }}">
              <button class="tg-btn primary" type="submit">Upload photos</button>
            </form>
          @endif
        </article>
      @empty
        <p>No school events are available for this institution yet. Create an event in the school calendar first.</p>
      @endforelse
    </div>
  </section>

  <section class="tg-card" style="margin-top:18px">
    <div class="tg-section-head"><div><h2>Event gallery</h2><p>Photos from events across your authorised institution(s).</p></div><span class="tg-status">{{ $images->total() }} photos</span></div>
    <div class="tg-gallery-grid">
      @forelse($images as $image)
        <article class="tg-gallery-image">
          <a href="{{ $image->full_path }}" target="_blank" rel="noopener"><img src="{{ $image->full_path }}" alt="Event photograph" loading="lazy"></a>
          <div class="tg-gallery-image-info">
            <strong>{{ optional($image->event)->title ?: 'School event' }}</strong>
            <span>Added {{ optional($image->created_at)->format('d M Y') ?: '—' }}</span>
            @if($canManageGallery)
              <form method="POST" action="{{ route('tagore.gallery.images.destroy',$image->id) }}" onsubmit="return confirm('Delete this gallery image?')">
                @csrf @method('DELETE')
                <button class="tg-btn" type="submit" style="margin-top:8px">Delete image</button>
              </form>
            @endif
          </div>
        </article>
      @empty
        <p>No event photos have been uploaded yet.</p>
      @endforelse
    </div>
    <div style="margin-top:16px">{{ $images->links() }}</div>
  </section>
</div>
</body>
</html>
