@extends('layouts.app')
@section('base-content')
@php
$formSnapshot = isset($editingPage) && $editingPage ? (json_decode($editingPage->draft_snapshot_json ?? '', true) ?: []) : [];
$formBlocks = $formSnapshot['content_json'] ?? ($editingPage->content_json ?? '[]');
$formLocale = $formSnapshot['locale'] ?? ($editingPage->locale ?? 'en');
@endphp
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}"><style>
.tg-builder-toolbar{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:10px 0}
.tg-builder-canvas{display:grid;gap:12px;margin:12px 0}
.tg-builder-card{border:1px solid #d9e2ec;border-radius:14px;padding:14px;background:#fff;cursor:grab}
.tg-builder-card.dragging{opacity:.45;border-style:dashed}
.tg-builder-card.drag-target{border-color:#3867a8;background:#f4f8ff}
.tg-builder-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.tg-builder-title{font-weight:700;color:#172b4d}
.tg-builder-actions{display:flex;gap:6px;flex-wrap:wrap}
.tg-builder-actions button,.tg-builder-advanced button{border:1px solid #cbd5e1;border-radius:8px;background:#f8fafc;padding:6px 9px;cursor:pointer}
.tg-builder-actions button:disabled{opacity:.4;cursor:not-allowed}
.tg-builder-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:12px}
.tg-builder-fields label{display:grid;gap:5px;font-size:.86rem;color:#334155}
.tg-builder-fields input,.tg-builder-fields textarea{box-sizing:border-box;width:100%;border:1px solid #cbd5e1;border-radius:8px;padding:9px;font:inherit;background:#fff;color:#0f172a}
.tg-builder-fields textarea{min-height:76px;resize:vertical}
.tg-builder-advanced{margin-top:12px;padding:10px;border:1px solid #d9e2ec;border-radius:10px}
.tg-builder-advanced summary{cursor:pointer;font-weight:600}
.tg-builder-advanced textarea{display:block;width:100%;margin:10px 0;box-sizing:border-box}
.tg-builder-empty{padding:18px;border:1px dashed #cbd5e1;border-radius:12px;color:#64748b;text-align:center}
@media(max-width:640px){.tg-builder-fields{grid-template-columns:1fr}.tg-builder-head{align-items:flex-start}}
</style>
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Website Management</span></div></div><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Website CMS</span><h1>Manage institution websites</h1><p>Create pages, preview drafts and publish approved public content without changing application code.</p></div></section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Institution websites</h2><p>Each institution has an isolated website workspace. Custom domains and TLS activation require a later verified release.</p></div></div>
<form method="POST" action="{{ route('tagore.website.site.store') }}" class="tg-form">@csrf<div class="tg-grid"><label class="tg-field"><span>Institution</span><select id="website-site-institution" name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></label></div><button class="tg-btn primary">Create / open website workspace</button></form>
@if($sites->isNotEmpty())
<div class="tg-table-wrap"><table class="tg-table"><thead><tr><th>Institution site</th><th>Public URL</th><th>Status</th></tr></thead><tbody>@foreach($sites as $site)<tr><td>{{ $site->site_name }}</td><td><a href="{{ route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => 'home']) }}" target="_blank" rel="noopener">/website/{{ $site->site_key }}/home</a>@if($site->status === 'published' && ($site->sitemap_enabled ?? true))<br><a class="tg-inline-link" href="{{ route('tagore.website.sitemap', ['siteKey' => $site->site_key]) }}" target="_blank" rel="noopener">XML sitemap</a>@endif</td><td>{{ ucfirst($site->status) }}</td></tr>@endforeach</tbody></table></div>
@foreach($sites as $site)
<details class="tg-builder-advanced">
    <summary>Navigation, footer and appearance · {{ $site->site_name }}</summary>
    <form method="POST" action="{{ route('tagore.website.site.settings', $site->id) }}" class="tg-form">
        @csrf @method('PATCH')
        <div class="tg-grid">
            <label class="tg-field" style="grid-column:1/-1"><span>Main navigation JSON · internal page slugs only</span><textarea name="navigation_json" rows="5">{{ json_encode(json_decode($site->navigation_json ?? '[]', true) ?: [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</textarea></label>
            <label class="tg-field" style="grid-column:1/-1"><span>Footer contact and links JSON</span><textarea name="footer_json" rows="5">{{ json_encode(json_decode($site->footer_json ?? '{}', true) ?: ['address' => '', 'email' => '', 'phone' => '', 'links' => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</textarea></label>
            <label class="tg-field" style="grid-column:1/-1"><span>Theme colours JSON · hex values only</span><textarea name="theme_json" rows="5">{{ json_encode(json_decode($site->theme_json ?? '{}', true) ?: ['primary' => '#102b50', 'accent' => '#d3a94f', 'background' => '#f5f7fb', 'surface' => '#ffffff', 'text' => '#17243b'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</textarea></label>
            <label class="tg-field"><span><input type="hidden" name="sitemap_enabled" value="0"><input type="checkbox" name="sitemap_enabled" value="1" @checked((bool) ($site->sitemap_enabled ?? true))> Enable public XML sitemap</span></label>
        </div>
        <button class="tg-btn primary">Save website settings</button>
    </form>
</details>
@endforeach
@endif
</section>
<section class="tg-card">
<div class="tg-section-head"><div><h2>Website performance · last 30 days</h2><p>Privacy-preserving aggregate page views. No visitor IP addresses or personal browsing profiles are stored.</p></div><span class="tg-status">{{ number_format($websiteTotalViews) }} page views</span></div>
@if($websiteAnalytics->isNotEmpty())
<div class="tg-table-wrap"><table class="tg-table"><thead><tr><th>Institution</th><th>Page</th><th>Views</th><th>Last viewed</th></tr></thead><tbody>
@foreach($websiteAnalytics as $metric)<tr><td>{{ $metric->display_name }}</td><td>{{ $metric->title }} <small>/{{ $metric->slug }}</small></td><td><strong>{{ number_format((int)$metric->views) }}</strong></td><td>{{ $metric->last_view }}</td></tr>@endforeach
</tbody></table></div>
@else
<div class="tg-builder-empty">No public page views recorded in the last 30 days. Publish a page and share its public URL to begin measuring visits.</div>
@endif
</section>
<section class="tg-card">
<div class="tg-section-head"><div><h2>Institution media library</h2><p>Upload approved JPEG, PNG, WebP or AVIF images. Files are stored under the selected institution with generated names; SVG and arbitrary file uploads are rejected.</p></div></div>
<form method="POST" action="{{ route('tagore.website.media.store') }}" enctype="multipart/form-data" class="tg-form">
    @csrf
    <div class="tg-grid">
        <label class="tg-field"><span>Institution</span><select id="website-media-institution" name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></label>
        <label class="tg-field"><span>Image file · max 5 MB</span><input type="file" name="media_file" accept=".jpg,.jpeg,.png,.webp,.avif,image/jpeg,image/png,image/webp,image/avif" required></label>
        <label class="tg-field" style="grid-column:1/-1"><span>Accessible image description (alt text)</span><input name="alt_text" maxlength="255" required placeholder="Students participating in a science activity"></label>
    </div>
    <button class="tg-btn primary" type="submit">Upload to media library</button>
</form>
<div class="tg-table-wrap" style="margin-top:18px">
    <table class="tg-table"><thead><tr><th>Preview</th><th>Institution / file</th><th>Details</th><th>Public URL for page builder</th></tr></thead><tbody>
    @forelse($media as $asset)
        @php $assetUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($asset->path); @endphp
        <tr>
            <td><img src="{{ $assetUrl }}" alt="{{ $asset->alt_text }}" loading="lazy" style="width:112px;height:76px;object-fit:cover;border-radius:9px"></td>
            <td><strong>{{ $asset->display_name }}</strong><div class="tg-section-note">{{ $asset->original_name }}</div><div class="tg-section-note">{{ $asset->alt_text }}</div></td>
            <td>{{ strtoupper($asset->mime_type) }}<br>{{ number_format($asset->size_bytes / 1024) }} KB</td>
            <td><input type="url" readonly value="{{ $assetUrl }}" aria-label="Public image URL" style="width:100%;min-width:220px"></td>
        </tr>
    @empty
        <tr><td colspan="4">No images uploaded yet. Upload institution-approved images to reuse them in hero, image and gallery sections.</td></tr>
    @endforelse
    </tbody></table>
</div>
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
<label class="tg-field"><span>Schedule publication (optional)</span><input type="datetime-local" name="scheduled_publish_at" value="{{ old('scheduled_publish_at', !empty($editingPage?->scheduled_publish_at) ? \Carbon\Carbon::parse($editingPage->scheduled_publish_at)->format('Y-m-d\\TH:i') : '') }}"><small>Leave blank to keep this as a manual draft.</small></label>
<label class="tg-field" style="grid-column:1/-1"><span>Introduction text</span><textarea name="body" rows="3" maxlength="20000">{{ old('body', $formSnapshot['body'] ?? ($editingPage->body ?? '')) }}</textarea></label>
<div class="tg-field" style="grid-column:1/-1"><span>Visual page builder</span>
<div class="tg-builder-toolbar"><select id="tg-section-type" aria-label="Section type"><option value="hero">Hero</option><option value="text">Text section</option><option value="stats">Statistic</option><option value="feature">Feature</option><option value="image">Image</option><option value="gallery">Gallery</option><option value="testimonial">Testimonial</option><option value="contact">Contact</option><option value="cta">Call to action</option><option value="faq">FAQ</option></select><button class="tg-btn" type="button" id="tg-add-section">Add section</button><select id="tg-page-preset" aria-label="Page preset"><option value="">Choose a page starter…</option><option value="admissions">Admissions landing page</option><option value="profile">Institute profile</option><option value="contact">Contact page</option></select><button class="tg-btn" type="button" id="tg-apply-preset">Load starter</button></div>
<div id="tg-builder-canvas" class="tg-builder-canvas" aria-live="polite"></div>
<details class="tg-builder-advanced"><summary>Advanced JSON editor</summary><textarea id="tg-blocks-json" name="blocks_json" rows="10">{{ old('blocks_json', json_encode(json_decode($formBlocks ?: '[]', true) ?: [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea><button class="tg-btn" type="button" id="tg-reload-json">Reload visual editor from JSON</button></details>
<noscript><p>JavaScript is disabled. Open the Advanced JSON editor and edit the section array directly.</p></noscript>
<small>Drag sections to reorder, or use the move buttons. Content is escaped at render time; image and button links must use HTTPS.</small></div>
<button class="tg-btn primary">{{ $editingPage ? 'Save draft changes' : 'Save draft' }}</button>
@if($editingPage)<a class="tg-btn" href="{{ route('tagore.website.index') }}">Cancel edit</a>@endif
</form>@endif
</section>
<section class="tg-card"><div class="tg-section-head"><div><h2>Pages and publishing</h2><p>Only Owner and Principal can publish. Every publish creates an immutable revision snapshot.</p></div></div>
<div class="tg-table-wrap"><table class="tg-table"><thead><tr><th>Institution</th><th>Page</th><th>Status</th><th>Scheduled publication</th><th>Actions</th></tr></thead><tbody>@forelse($pages as $page)<tr><td>{{ $page->display_name }}</td><td>{{ $page->title }} <small>/{{ $page->slug }}</small><br><a class="tg-inline-link" href="{{ route('tagore.website.index', ['edit' => $page->id]) }}">Edit</a>@if($page->status === 'published' && $page->draft_snapshot_json)<small> · Draft changes pending</small>@endif</td><td>{{ ucfirst($page->status) }}</td><td>{{ $page->scheduled_publish_at ? \Carbon\Carbon::parse($page->scheduled_publish_at)->format('d M Y, H:i') : '—' }}</td><td><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="tg-inline-link" href="{{ URL::temporarySignedRoute('tagore.website.preview', now()->addMinutes(20), ['pageId' => $page->id]) }}" target="_blank" rel="noopener">Preview</a>@if($roles->contains('OWNER') || $roles->contains('PRINCIPAL'))<form method="POST" action="{{ route('tagore.website.pages.publish', $page->id) }}">@csrf @method('PATCH')<button class="tg-btn primary" type="submit">Publish</button></form>@endif</div></td></tr>@empty<tr><td colspan="5">No pages created yet.</td></tr>@endforelse</tbody></table></div>
<div class="tg-section-head" style="margin-top:20px"><div><h2>Revision history & rollback</h2><p>Restore an older revision into a draft. The live page is not changed until the restored draft is reviewed and published.</p></div></div>
<div class="tg-table-wrap"><table class="tg-table"><thead><tr><th>Page</th><th>Version</th><th>Event</th><th>Actor</th><th>Created</th><th>Action</th></tr></thead><tbody>
@forelse($revisions as $revision)<tr><td>{{ $revision->page_title }} <small>/{{ $revision->page_slug }}</small></td><td>{{ $revision->version }}</td><td>{{ strtoupper($revision->event) }}</td><td>{{ $revision->actor_name ?: 'System' }}</td><td>{{ $revision->created_at }}</td><td>@if($roles->contains('OWNER') || $roles->contains('PRINCIPAL'))<form method="POST" action="{{ route('tagore.website.pages.revisions.restore', [$revision->page_id,$revision->id]) }}">@csrf @method('PATCH')<button class="tg-btn" type="submit">Restore as draft</button></form>@endif</td></tr>@empty<tr><td colspan="6">No revisions archived yet.</td></tr>@endforelse
</tbody></table></div>
</section></div></div>
<script>
(() => {
    const editor = document.getElementById('tg-blocks-json');
    const canvas = document.getElementById('tg-builder-canvas');
    const typeSelect = document.getElementById('tg-section-type');
    const addButton = document.getElementById('tg-add-section');
    const presetSelect = document.getElementById('tg-page-preset');
    const presetButton = document.getElementById('tg-apply-preset');
    const reloadButton = document.getElementById('tg-reload-json');
    if (!editor || !canvas || !addButton || !presetButton) return;

    const fieldDefinitions = {
        hero: [['heading','Heading','input'],['body','Introduction','textarea']],
        text: [['heading','Heading','input'],['body','Text','textarea']],
        stats: [['value','Statistic value','input'],['label','Statistic label','input']],
        feature: [['heading','Feature heading','input'],['body','Description','textarea']],
        image: [['image_url','Image HTTPS URL','url'],['image_alt','Accessible image description','input'],['caption','Caption','input']],
        gallery: [['heading','Gallery heading','input'],['images_json','Image URLs (one per line)','gallery'],['caption','Caption','input']],
        testimonial: [['quote','Testimonial','textarea'],['author','Author','input'],['role','Role','input']],
        contact: [['heading','Heading','input'],['address','Address','textarea'],['email','Email','email'],['phone','Phone','tel']],
        cta: [['heading','Heading','input'],['body','Description','textarea'],['button_label','Button label','input'],['button_url','Button HTTPS URL','url']],
        faq: [['question','Question','input'],['answer','Answer','textarea']]
    };
    const labels = {hero:'Hero',text:'Text section',stats:'Statistic',feature:'Feature',image:'Image',gallery:'Gallery',testimonial:'Testimonial',contact:'Contact',cta:'Call to action',faq:'FAQ'};
    const samples = {
        hero:{type:'hero',heading:'Your heading',body:'Add your introduction.'},
        text:{type:'text',heading:'Section heading',body:'Add your content.'},
        stats:{type:'stats',value:'0',label:'Add a statistic label'},
        feature:{type:'feature',heading:'Feature heading',body:'Describe this programme or benefit.'},
        image:{type:'image',image_url:'https://example.com/image.jpg',image_alt:'Describe the image',caption:''},
        gallery:{type:'gallery',heading:'Gallery',images_json:'[]',caption:''},
        testimonial:{type:'testimonial',quote:'Add an approved testimonial.',author:'Name',role:'Parent / Student / Alumni'},
        contact:{type:'contact',heading:'Contact us',address:'Campus address',email:'office@example.com',phone:'+91 00000 00000'},
        cta:{type:'cta',heading:'Take the next step',body:'Tell visitors what to do next.',button_label:'Learn more',button_url:'https://example.com'},
        faq:{type:'faq',question:'Frequently asked question',answer:'Add a clear answer.'}
    };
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

    let blocks = [];
    let draggingIndex = null;
    let advancedDirty = false;
    const sync = () => { editor.value = JSON.stringify(blocks, null, 2); advancedDirty = false; };
    const readAdvanced = () => {
        if (!advancedDirty) return true;
        try {
            const parsed = JSON.parse(editor.value || '[]');
            if (!Array.isArray(parsed)) throw new Error('Sections must be a JSON array.');
            blocks = parsed;
            render();
            return false;
        } catch (error) { window.alert(error.message); return false; }
    };
    const makeButton = (text, action, disabled = false) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = text;
        button.disabled = disabled;
        button.addEventListener('click', action);
        return button;
    };
    const makeField = (block, index, [key, labelText, kind]) => {
        const label = document.createElement('label');
        const caption = document.createElement('span');
        caption.textContent = labelText;
        label.append(caption);
        const control = document.createElement(kind === 'textarea' || kind === 'gallery' ? 'textarea' : 'input');
        if (kind !== 'textarea' && kind !== 'gallery') control.type = kind === 'url' || kind === 'email' || kind === 'tel' ? kind : 'text';
        if (kind === 'gallery') {
            try {
                const urls = JSON.parse(block.images_json || '[]');
                control.value = Array.isArray(urls) ? urls.join('\n') : '';
            } catch (_) { control.value = ''; }
            control.placeholder = 'https://example.org/campus-1.jpg\nhttps://example.org/campus-2.jpg';
        } else {
            control.value = block[key] ?? '';
        }
        control.addEventListener('input', () => {
            if (!blocks[index]) return;
            block[key] = kind === 'gallery'
                ? JSON.stringify(control.value.split(/\r?\n/).map(value => value.trim()).filter(Boolean))
                : control.value;
            sync();
        });
        label.append(control);
        return label;
    };
    const move = (from, to) => {
        if (!readAdvanced()) return;
        if (from < 0 || to < 0 || from >= blocks.length || to >= blocks.length || from === to) return;
        const [item] = blocks.splice(from, 1);
        blocks.splice(to, 0, item);
        render();
    };
    const render = () => {
        canvas.replaceChildren();
        if (!blocks.length) {
            const empty = document.createElement('div');
            empty.className = 'tg-builder-empty';
            empty.textContent = 'No sections yet. Add a section or load a starter layout to begin.';
            canvas.append(empty);
            sync();
            return;
        }
        blocks.forEach((block, index) => {
            const card = document.createElement('section');
            card.className = 'tg-builder-card';
            card.draggable = true;
            card.dataset.index = String(index);
            const header = document.createElement('div');
            header.className = 'tg-builder-head';
            const title = document.createElement('strong');
            title.className = 'tg-builder-title';
            title.textContent = `${index + 1}. ${labels[block.type] || 'Unsupported section'}`;
            const actions = document.createElement('div');
            actions.className = 'tg-builder-actions';
            actions.append(
                makeButton('↑ Move up', () => move(index, index - 1), index === 0),
                makeButton('↓ Move down', () => move(index, index + 1), index === blocks.length - 1),
                makeButton('Remove', () => { blocks.splice(index, 1); render(); })
            );
            header.append(title, actions);
            card.append(header);
            const fields = document.createElement('div');
            fields.className = 'tg-builder-fields';
            (fieldDefinitions[block.type] || []).forEach(definition => fields.append(makeField(block, index, definition)));
            if (!fields.childElementCount) {
                const note = document.createElement('p');
                note.textContent = 'This section type is not supported by the visual editor. Review it in Advanced JSON.';
                fields.append(note);
            }
            card.append(fields);
            card.addEventListener('dragstart', event => {
                if (event.target.closest('input, textarea, button, select')) { event.preventDefault(); return; }
                draggingIndex = index;
                card.classList.add('dragging');
                if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
            });
            card.addEventListener('dragover', event => {
                event.preventDefault();
                card.classList.add('drag-target');
            });
            card.addEventListener('dragleave', () => card.classList.remove('drag-target'));
            card.addEventListener('drop', event => {
                event.preventDefault();
                card.classList.remove('drag-target');
                move(draggingIndex, index);
                draggingIndex = null;
            });
            card.addEventListener('dragend', () => {
                card.classList.remove('dragging');
                canvas.querySelectorAll('.drag-target').forEach(item => item.classList.remove('drag-target'));
                draggingIndex = null;
            });
            canvas.append(card);
        });
        sync();
    };

    addButton.addEventListener('click', () => {
        if (!readAdvanced()) return;
        const sample = samples[typeSelect.value];
        if (!sample) return;
        blocks.push(JSON.parse(JSON.stringify(sample)));
        render();
    });
    presetButton.addEventListener('click', () => {
        if (!readAdvanced()) return;
        const preset = presetSelect.value;
        if (!preset || !starters[preset]) return;
        if (blocks.length && !window.confirm('Replace the current page sections with this starter?')) return;
        blocks = JSON.parse(JSON.stringify(starters[preset]));
        render();
    });
    if (reloadButton) {
        reloadButton.addEventListener('click', () => {
            try {
                const parsed = JSON.parse(editor.value || '[]');
                if (!Array.isArray(parsed)) throw new Error('Sections must be a JSON array.');
                blocks = parsed;
                render();
            } catch (error) { window.alert(error.message); }
        });
    }
    editor.addEventListener('input', () => { advancedDirty = true; });
    const form = editor.closest('form');
    if (form) form.addEventListener('submit', event => {
        if (advancedDirty) {
            try {
                const parsed = JSON.parse(editor.value || '[]');
                if (!Array.isArray(parsed)) throw new Error('Sections must be a JSON array.');
                blocks = parsed;
            } catch (error) { event.preventDefault(); window.alert(error.message); return; }
        }
        sync();
    });
    try {
        const initial = JSON.parse(editor.value || '[]');
        blocks = Array.isArray(initial) ? initial : [];
    } catch (_) { blocks = []; }
    render();
})();
</script>
@endsection
