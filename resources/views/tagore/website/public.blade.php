<!doctype html>
<html lang="{{ $page->locale ?? 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->meta_title ?: $page->title }}</title>
    <meta name="description" content="{{ $page->meta_description }}">
    <meta name="robots" content="{{ $preview ? 'noindex,nofollow' : 'index,follow' }}">
    <meta property="og:title" content="{{ $page->meta_title ?: $page->title }}">
    <meta property="og:description" content="{{ $page->meta_description }}">
    <meta property="og:type" content="website">
    @if(!empty($page->og_image_url))<meta property="og:image" content="{{ $page->og_image_url }}">@endif
    @if(!empty($page->canonical_url) && !$preview)<link rel="canonical" href="{{ $page->canonical_url }}">@elseif(!$preview && $site)<link rel="canonical" href="{{ route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => $page->slug], true) }}">@endif
    @if(!$preview && $site && ($site->sitemap_enabled ?? true))
        <link rel="sitemap" type="application/xml" href="{{ route('tagore.website.sitemap', ['siteKey' => $site->site_key]) }}">
    @endif
    @php
        $theme = $site ? (is_array($site->theme_json) ? $site->theme_json : (json_decode($site->theme_json ?? '{}', true) ?: [])) : [];
        $navigation = $site ? (is_array($site->navigation_json) ? $site->navigation_json : (json_decode($site->navigation_json ?? '[]', true) ?: [])) : [];
        $footer = $site ? (is_array($site->footer_json) ? $site->footer_json : (json_decode($site->footer_json ?? '{}', true) ?: [])) : [];
        $primary = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($theme['primary'] ?? '')) ? $theme['primary'] : '#102b50';
        $accent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($theme['accent'] ?? '')) ? $theme['accent'] : '#d3a94f';
        $background = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($theme['background'] ?? '')) ? $theme['background'] : '#f5f7fb';
        $surface = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($theme['surface'] ?? '')) ? $theme['surface'] : '#ffffff';
        $textColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($theme['text'] ?? '')) ? $theme['text'] : '#17243b';
        $blocks = is_array($page->content_json) ? $page->content_json : (json_decode($page->content_json ?? '[]', true) ?: []);
    @endphp
    <style>
        :root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:{{ $textColor }};background:{{ $background }};--site-primary:{{ $primary }};--site-accent:{{ $accent }};--site-surface:{{ $surface }}}
        *{box-sizing:border-box}body{margin:0;background:{{ $background }}}a{color:var(--site-primary)}
        .bar{background:var(--site-primary);color:white;padding:18px max(22px,calc((100% - 1120px)/2));display:flex;justify-content:space-between;align-items:center;gap:20px;flex-wrap:wrap}
        .brand{font-weight:800;letter-spacing:.02em;color:white;text-decoration:none}.nav{display:flex;gap:16px;flex-wrap:wrap}.nav a{color:white;text-decoration:none;font-weight:650}.nav a:hover{text-decoration:underline}
        .wrap{max-width:1120px;margin:42px auto;padding:0 22px}.preview{background:#fff4d8;color:#694b0b;padding:12px 20px;text-align:center;font-weight:700}
        .hero{padding:56px 48px;border-radius:24px;background:linear-gradient(120deg,var(--site-primary),#24618a);color:#fff}
        .hero h1{font-size:clamp(2rem,5vw,3.8rem);line-height:1.08;margin:0 0 16px}.hero p{font-size:1.12rem;line-height:1.7;max-width:760px}
        .section{background:var(--site-surface);border:1px solid #e4eaf2;border-radius:18px;padding:28px;margin:20px 0;box-shadow:0 12px 35px #102b500d}.section h2{margin-top:0}
        .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px}.stat{background:{{ $background }};border-radius:14px;padding:20px}.stat b{display:block;font-size:1.8rem;color:var(--site-primary)}
        .cta a{display:inline-block;background:var(--site-accent);color:#14243a;text-decoration:none;padding:13px 20px;border-radius:999px;font-weight:700}
        .footer{background:var(--site-primary);color:#fff;padding:30px max(22px,calc((100% - 1120px)/2));display:grid;gap:12px}.footer a{color:#fff}.footer-links{display:flex;gap:14px;flex-wrap:wrap}
        .enquiry-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.enquiry-grid label{display:grid;gap:6px;font-weight:650}.enquiry-grid input,.enquiry-grid textarea{width:100%;padding:11px 12px;border:1px solid #cbd5e1;border-radius:10px;font:inherit}.enquiry-grid textarea{min-height:100px}.enquiry-submit{border:0;background:var(--site-primary);color:#fff;padding:13px 22px;border-radius:999px;font-weight:750;cursor:pointer}.gallery{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}.gallery img{width:100%;height:220px;object-fit:cover;border-radius:14px}
        @media(max-width:640px){.wrap{margin:20px auto}.hero{padding:32px 24px}.section{padding:22px}.bar{align-items:flex-start}.nav{gap:10px}}
    </style>
</head>
<body>
    @if($preview)<div class="preview">PRIVATE DRAFT PREVIEW — this page is not publicly published.</div>@endif
    <header class="bar">
        <a class="brand" href="{{ $site ? route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => 'home']) : '#' }}">{{ $site->site_name ?? 'Tagore Website Preview' }}</a>
        <nav class="nav" aria-label="Main navigation">
            @foreach($navigation as $link)
                @if(is_array($link) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) ($link['slug'] ?? '')))
                    <a href="{{ route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => $link['slug']]) }}">{{ $link['label'] ?? 'Page' }}</a>
                @endif
            @endforeach
        </nav>
    </header>
    <main class="wrap">
        @if(session('website_enquiry_success'))<div class="section" role="status">{{ session('website_enquiry_success') }}</div>@endif
        @if($errors->any())<div class="section" role="alert">Please review the enquiry details and submit again.</div>@endif
        <h1>{{ $page->title }}</h1>
        @if(count($blocks) === 0)
            <section class="section"><p style="white-space:pre-line">{{ $page->body }}</p></section>
        @endif
        @foreach($blocks as $block)
            @if(($block['type'] ?? '') === 'hero')
                <section class="hero"><h1>{{ $block['heading'] ?? $page->title }}</h1><p>{{ $block['body'] ?? '' }}</p></section>
            @elseif(($block['type'] ?? '') === 'text')
                <section class="section"><h2>{{ $block['heading'] ?? '' }}</h2><p style="white-space:pre-line;line-height:1.8">{{ $block['body'] ?? '' }}</p></section>
            @elseif(($block['type'] ?? '') === 'stats')
                <section class="section"><div class="stats"><div class="stat"><b>{{ $block['value'] ?? '' }}</b>{{ $block['label'] ?? '' }}</div></div></section>
            @elseif(($block['type'] ?? '') === 'cta')
                <section class="section cta"><h2>{{ $block['heading'] ?? '' }}</h2><p>{{ $block['body'] ?? '' }}</p>@if(!empty($block['button_url']))<a href="{{ $block['button_url'] }}" rel="noopener">{{ $block['button_label'] ?? 'Learn more' }}</a>@endif</section>
            @elseif(($block['type'] ?? '') === 'faq')
                <section class="section"><h2>{{ $block['question'] ?? '' }}</h2><p>{{ $block['answer'] ?? '' }}</p></section>
            @elseif(($block['type'] ?? '') === 'image' && !empty($block['image_url']))
                <figure class="section"><img src="{{ $block['image_url'] }}" alt="{{ $block['image_alt'] ?? '' }}" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" style="display:block;width:100%;max-height:560px;object-fit:cover;border-radius:14px"><figcaption>{{ $block['caption'] ?? '' }}</figcaption></figure>
            @elseif(($block['type'] ?? '') === 'gallery')
                <section class="section"><h2>{{ $block['heading'] ?? 'Gallery' }}</h2><div class="gallery">@foreach((json_decode($block['images_json'] ?? '[]', true) ?: []) as $imageUrl)<img src="{{ $imageUrl }}" alt="{{ $block['image_alt'] ?? 'Institution gallery image' }}" loading="lazy" referrerpolicy="strict-origin-when-cross-origin">@endforeach</div>@if(!empty($block['caption']))<p>{{ $block['caption'] }}</p>@endif</section>
            @elseif(($block['type'] ?? '') === 'testimonial')
                <section class="section"><blockquote style="margin:0;font-size:1.15rem;line-height:1.8">“{{ $block['quote'] ?? '' }}”</blockquote><p><strong>{{ $block['author'] ?? '' }}</strong>@if(!empty($block['role'])) · {{ $block['role'] }}@endif</p></section>
            @elseif(($block['type'] ?? '') === 'enquiry' && !$preview && $site)
                <section class="section"><h2>{{ $block['heading'] ?? 'Admission enquiry' }}</h2><p>{{ $block['body'] ?? 'Share your details and our admissions team will contact you.' }}</p>
                    <form method="POST" action="{{ route('tagore.website.enquiry', ['siteKey' => $site->site_key]) }}" class="enquiry-grid">@csrf
                        <label>Student name<input name="student_name" maxlength="150" autocomplete="name" required></label>
                        <label>Parent / guardian name<input name="parent_name" maxlength="150" autocomplete="name"></label>
                        <label>Mobile number<input name="mobile" maxlength="30" inputmode="tel" autocomplete="tel" required></label>
                        <label>Email address<input name="email" type="email" maxlength="190" autocomplete="email"></label>
                        <label>Class seeking admission<input name="class_name" maxlength="80"></label>
                        <label>Message<textarea name="message" maxlength="2000"></textarea></label>
                        <label><span><input type="checkbox" name="contact_permission" value="1" required> I agree that the admissions team may contact me about this enquiry.</span></label>
                        <label><span><input type="checkbox" name="marketing_consent" value="1"> I would also like to receive future admission updates and offers.</span></label>
                        <input type="hidden" name="campaign" value="{{ request()->query('campaign','') }}">
                        <input type="hidden" name="utm_source" value="{{ request()->query('utm_source','') }}">
                        <input type="hidden" name="utm_medium" value="{{ request()->query('utm_medium','') }}">
                        <input type="hidden" name="utm_content" value="{{ request()->query('utm_content','') }}">
                        <input type="hidden" name="utm_term" value="{{ request()->query('utm_term','') }}">
                        <div aria-hidden="true" style="position:absolute;left:-10000px"><label>Leave this field empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
                        <div><button class="enquiry-submit" type="submit">{{ $block['button_label'] ?? 'Submit enquiry' }}</button></div>
                    </form>
                </section>            @elseif(($block['type'] ?? '') === 'contact')
                <section class="section"><h2>{{ $block['heading'] ?? 'Contact' }}</h2>@if(!empty($block['address']))<p>{{ $block['address'] }}</p>@endif<div style="display:flex;gap:18px;flex-wrap:wrap">@if(!empty($block['email']))<a href="mailto:{{ $block['email'] }}">{{ $block['email'] }}</a>@endif @if(!empty($block['phone']))<a href="tel:{{ preg_replace('/[^0-9+]/', '', $block['phone']) }}">{{ $block['phone'] }}</a>@endif</div></section>
            @elseif(($block['type'] ?? '') === 'feature')
                <section class="section"><h2>{{ $block['heading'] ?? '' }}</h2><p style="line-height:1.8">{{ $block['body'] ?? '' }}</p></section>
            @endif
        @endforeach
        @if(count($blocks)>0 && $page->body)<section class="section"><p style="white-space:pre-line">{{ $page->body }}</p></section>@endif
    </main>
    <footer class="footer">
        <div><strong>{{ $site->site_name ?? 'Tagore' }}</strong></div>
        @if(!empty($footer['address']))<div>{{ $footer['address'] }}</div>@endif
        <div class="footer-links">
            @if(!empty($footer['email']))<a href="mailto:{{ $footer['email'] }}">{{ $footer['email'] }}</a>@endif
            @if(!empty($footer['phone']))<a href="tel:{{ preg_replace('/[^0-9+]/', '', $footer['phone']) }}">{{ $footer['phone'] }}</a>@endif
            @foreach(($footer['links'] ?? []) as $link)
                @if(is_array($link) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) ($link['slug'] ?? '')))
                    <a href="{{ route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => $link['slug']]) }}">{{ $link['label'] ?? 'Page' }}</a>
                @endif
            @endforeach
        </div>
        <div>© {{ date('Y') }} {{ $site->site_name ?? 'Tagore' }}</div>
    </footer>
</body>
</html>
