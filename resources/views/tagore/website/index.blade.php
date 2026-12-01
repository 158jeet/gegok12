@extends('layouts.app')
@section('base-content')
@php
$formSnapshot = isset($editingPage) && $editingPage ? (json_decode($editingPage->draft_snapshot_json ?? '', true) ?: []) : [];
$formBlocks = $formSnapshot['content_json'] ?? ($editingPage->content_json ?? '[]');
$formLocale = $formSnapshot['locale'] ?? ($editingPage->locale ?? 'en');
@endphp
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261128-cms2' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Website Management</span></div></div><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Website CMS</span><h1>Manage institution websites</h1><p>Create pages, preview drafts and publish approved public content without changing application code.</p></div></section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Institution websites</h2><p>Each institution has an isolated website workspace. Custom domains and TLS activation require a later verified release.</p></div></div>
<form method="POST" action="{{ route('tagore.website.site.store') }}" class="tg-form">@csrf<div class="tg-grid"><label class="tg-field"><span>Institution</span><select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></label></div><button class="tg-btn primary">Create / open website workspace</button></form>
@if($sites->isNotEmpty())<div class="tg-table-wrap"><table class="tg-table"><thead><tr><th>Institution site</th><th>Public URL</th><th>Status</th></tr></thead><tbody>@foreach($sites as $site)<tr><td>{{ $site->site_name }}</td><td><a href="{{ route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => 'home']) }}" target="_blank" rel="noopener">/website/{{ $site->site_key }}/home</a></td><td>{{ ucfirst($site->status) }}</td></tr>@endforeach</tbody></table></div>@endif
</section>
<section class="tg-card"><div class="tg-section-head"><div><h2>{{ $editingPage ? 'Edit page' : 'Page editor' }}</h2><p>Structured sections only. Scripts, arbitrary HTML, inline CSS and unsafe embeds are rejected. Changes to a published page remain a draft until republished.</p></div></div>
@if($sites->isEmpty())<p>Create a website workspace first.</p>@else
<form method="POST" action="{{ route('tagore.website.pages.store') }}" class="tg-form">@csrf
@if($editingPage)<input type="hidden" name="page_id" value="{{ $editingPage->id }}">@endif
<div class="tg-grid"><label class="tg-field"><span>Website</span><select name="site_id" required>@foreach($sites as $site)<option value="{{ $site->id }}" @selected(old('site_id', $editingPage ? $sites->firstWhere('institution_id', $editingPage->institution_id)->id : '') == $site->id)>{{ $site->site_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Page title</span><input name="title" maxlength="190" required value="{{ old('title', $formSnapshot['title'] ?? ($editingPage->title ?? '')) }}" placeholder="About Tagore"></label>
<label class="tg-field"><span>URL slug</span><input name="slug" maxlength="190" pattern="[a-z0-9]+(-[a-z0-9]+)*" required value="{{ old('slug', $formSnapshot['slug'] ?? ($editingPage->slug ?? '')) }}" placeholder="about-us"></label>
<label class="tg-field"><span>Language</span><select name="locale"><option value="en" @selected(old('locale', $formLocale) === 'en')>English</option><option value="hi" @selected(old('locale', $formLocale) === 'hi')>Hindi</option></select></label>
<label class="tg-field"><span>SEO title</span><input name="meta_title" maxlength="190" value="{{ old('meta_title', $formSnapshot['meta_title'] ?? ($editingPage->meta_title ?? '')) }}"></label>
<label class="tg-field"><span>SEO description</span><input name="meta_description" maxlength="500" value="{{ old('meta_description', $formSnapshot['meta_description'] ?? ($editingPage->meta_description ?? '')) }}"></label>
<label class="tg-field" style="grid-column:1/-1"><span>Introduction text</span><textarea name="body" rows="3" maxlength="20000">{{ old('body', $formSnapshot['body'] ?? ($editingPage->body ?? '')) }}</textarea></label>
<div class="tg-field" style="grid-column:1/-1"><span>Visual section builder</span><div style="display:flex;gap:8px;flex-wrap:wrap;margin:8px 0"><select id="tg-section-type" aria-label="Section type"><option value="hero">Hero</option><option value="text">Text section</option><option value="stats">Statistic</option><option value="feature">Feature</option><option value="image">Image</option><option value="gallery">Gallery</option><option value="testimonial">Testimonial</option><option value="contact">Contact</option><option value="cta">Call to action</option><option value="faq">FAQ</option></select><button class="tg-btn" type="button" id="tg-add-section">Add section</button><select id="tg-page-preset" aria-label="Page preset"><option value="">Choose a page starter…</option><option value="admissions">Admissions landing page</option><option value="profile">Institute profile</option><option value="contact">Contact page</option></select><button class="tg-btn" type="button" id="tg-apply-preset">Load starter</button></div><small>Choose a section to insert a safe editable block. Reorder sections by moving their JSON objects in the editor. Scripts, raw HTML and unsafe embeds are never accepted.</small></div>
<label class="tg-field" style="grid-column:1/-1"><span>Page sections</span><textarea id="tg-blocks-json" name="blocks_json" rows="10">{{ old('blocks_json', json_encode(json_decode($formBlocks ?: '[]', true) ?: [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea><small>Supported: hero, text, stats, feature, image, gallery, testimonial, contact, cta and faq. Text is escaped during rendering; images and buttons require HTTPS URLs.</small></label></div>
<button class="tg-btn primary">{{ $editingPage ? 'Save draft changes' : 'Save draft' }}</button>
@if($editingPage)<a class="tg-btn" href="{{ route('tagore.website.index') }}">Cancel edit</a>@endif
</form>@endif
</section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Pages and publishing</h2><p>Only Owner and Principal can publish. Every publish creates an immutable revision snapshot.</p></div></div>
<div class="tg-table-wrap"><table class="tg-table"><thead><tr><th>Institution</th><th>Page</th><th>Status</th><th>Actions</th></tr></thead><tbody>@forelse($pages as $page)<tr><td>{{ $page->display_name }}</td><td>{{ $page->title }} <small>/{{ $page->slug }}</small><br><a class="tg-inline-link" href="{{ route('tagore.website.index', ['edit' => $page->id]) }}">Edit</a>@if($page->status === 'published' && $page->draft_snapshot_json)<small> · Draft changes pending</small>@endif</td><td>{{ ucfirst($page->status) }}</td><td><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="tg-inline-link" href="{{ URL::temporarySignedRoute('tagore.website.preview', now()->addMinutes(20), ['pageId' => $page->id]) }}" target="_blank" rel="noopener">Preview</a>@if($roles->contains('OWNER') || $roles->contains('PRINCIPAL'))<form method="POST" action="{{ route('tagore.website.pages.publish', $page->id) }}">@csrf @method('PATCH')<button class="tg-btn primary" type="submit">Publish</button></form>@endif</div></td></tr>@empty<tr><td colspan="4">No pages created yet.</td></tr>@endforelse</tbody></table></div>
</section></div></div>
<script>
(() => {
    const editor = document.getElementById('tg-blocks-json');
    const typeSelect = document.getElementById('tg-section-type');
    const addButton = document.getElementById('tg-add-section');
    const presetSelect = document.getElementById('tg-page-preset');
    const presetButton = document.getElementById('tg-apply-preset');
    if (!editor || !addButton || !presetButton) return;
    const starters = {
        admissions: [
            {type:'hero',heading:'Admissions Open',body:'Discover a learning environment built around strong foundations, confidence and future-ready skills.'},
            {type:'feature',heading:'Why choose our institution',body:'Experienced educators, a supportive campus and a balanced academic programme.'},
            {type:'stats',value:'100%',label:'A commitment to every learner'},
            {type:'cta',heading:'Begin your admission journey',body:'Contact our admissions team to learn about eligibility and the next steps.',button_label:'Contact admissions',button_url:'https://example.com/admissions'}
        ],
        profile: [
            {type:'hero',heading:'Welcome to our institution',body:'A place to learn, grow and prepare for tomorrow.'},
            {type:'text',heading:'Our vision',body:'Add your institution story, values and educational approach here.'},
            {type:'gallery',heading:'Campus gallery',images_json:'[]',caption:'Add HTTPS image URLs to the gallery list.'},
            {type:'testimonial',quote:'Add an approved parent, student or alumni testimonial.',author:'Community member',role:'Parent / Alumni'}
        ],
        contact: [
            {type:'hero',heading:'We are here to help',body:'Connect with our office for admissions, academics and campus enquiries.'},
            {type:'contact',heading:'Contact our institution',address:'Add your campus address',email:'office@example.com',phone:'+91 00000 00000'}
        ]
    };
    const readBlocks = () => { const parsed = JSON.parse(editor.value || '[]'); if (!Array.isArray(parsed)) throw new Error('Sections must be a JSON array.'); return parsed; };
    addButton.addEventListener('click', () => {
        const type = typeSelect.value;
        const samples = {
            hero:{type,heading:'Your heading',body:'Add your introduction.'}, text:{type,heading:'Section heading',body:'Add your content.'},
            stats:{type,value:'0',label:'Add a statistic label'}, feature:{type,heading:'Feature heading',body:'Describe this programme or benefit.'},
            image:{type,image_url:'https://example.com/image.jpg',image_alt:'Describe the image',caption:''},
            gallery:{type,heading:'Gallery',images_json:'[]',caption:''}, testimonial:{type,quote:'Add an approved testimonial.',author:'Name',role:'Parent / Student / Alumni'},
            contact:{type,heading:'Contact us',address:'Campus address',email:'office@example.com',phone:'+91 00000 00000'},
            cta:{type,heading:'Take the next step',body:'Tell visitors what to do next.',button_label:'Learn more',button_url:'https://example.com'},
            faq:{type,question:'Frequently asked question',answer:'Add a clear answer.'}
        };
        try { const blocks=readBlocks(); blocks.push(samples[type]); editor.value=JSON.stringify(blocks,null,2); editor.focus(); }
        catch(error){ window.alert(error.message); }
    });
    presetButton.addEventListener('click', () => {
        const preset = presetSelect.value;
        if (!preset || !starters[preset]) return;
        if (editor.value.trim() && editor.value.trim() !== '[]' && !window.confirm('Replace the current page sections with this starter?')) return;
        editor.value=JSON.stringify(starters[preset],null,2);
    });
})();
</script>
@endsection
