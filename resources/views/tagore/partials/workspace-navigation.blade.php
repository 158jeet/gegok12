@php
    $tgUser = auth()->user();
    $tgHome = (int) ($tgUser->usergroup_id ?? 0) === 7 ? route('tagore.parent.dashboard') : route('tagore.dashboard');
    $tgInitials = collect(preg_split('/\\s+/', trim((string) ($tgUser->name ?? 'User'))))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
@endphp
<header class="tg-topbar tg-shell-topbar">
    <a class="tg-brand" href="{{ $tgHome }}" style="text-decoration:none">
        <img class="tg-logo" src="{{ asset('uploads/tgi-logo.webp') }}" alt="Tagore Group of Institutions">
        <div><strong>Tagore ERP</strong><span>Tagore Group of Institutions</span></div>
    </a>
    <div class="tg-top-actions">
        <label class="tg-global-search" for="tg-global-search-input">
            <span aria-hidden="true">⌕</span>
            <input id="tg-global-search-input" type="search" aria-label="Search Tagore ERP" placeholder="Search students, pages & tools…" autocomplete="off">
            <kbd>Ctrl /</kbd>
        </label>
        <div class="tg-search-results" id="tg-global-search-results" hidden role="listbox" aria-label="Search results"></div>
        <details class="tg-user-menu">
            <summary aria-label="Open account menu">
                <span class="tg-avatar" aria-hidden="true">{{ $tgInitials ?: 'U' }}</span>
                <span class="tg-user-summary"><strong>{{ $tgUser->name ?? 'User' }}</strong><small>{{ $tgUser->email ?? 'Account' }}</small></span>
                <span class="tg-user-chevron" aria-hidden="true">⌄</span>
            </summary>
            <div class="tg-user-menu-panel">
                <div class="tg-user-menu-identity"><span class="tg-avatar">{{ $tgInitials ?: 'U' }}</span><span><strong>{{ $tgUser->name ?? 'User' }}</strong><small>{{ $tgUser->email ?? '' }}</small></span></div>
                <a href="{{ route('tagore.profile.edit') }}"><span aria-hidden="true">◉</span> Profile &amp; account settings</a>
                <a href="{{ route('tagore.communication.preferences') }}"><span aria-hidden="true">⚙</span> Preferences</a>
                <div class="tg-menu-divider"></div>
                <div class="tg-display-settings">
                    <span class="tg-display-label">Display size</span>
                    <div class="tg-display-options">
                        <button type="button" data-tg-scale="100">Default</button>
                        <button type="button" data-tg-scale="90">Fit screen</button>
                        <button type="button" data-tg-scale="80">80%</button>
                        <button type="button" data-tg-scale="85">85%</button>
                        <button type="button" data-tg-scale="110">110%</button>
                    </div>
                    <span class="tg-display-label">Spacing</span>
                    <div class="tg-display-options">
                        <button type="button" data-tg-density="normal">Default</button>
                        <button type="button" data-tg-density="compact">Compact</button>
                    </div>
                    <label class="tg-display-device"><input type="checkbox" data-tg-local checked> Only on this device</label>
                    <button type="button" class="tg-display-reset" data-tg-reset>Reset display</button>
                </div>
                <div class="tg-menu-divider"></div>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" id="tagore-logout"><span aria-hidden="true">↪</span> Logout</button></form>
            </div>
        </details>
    </div>
</header>
<style>
.tg-shell-topbar{position:relative;z-index:100;display:flex;align-items:center;gap:22px;min-height:68px;padding:10px 22px;background:#fff;border-bottom:1px solid #e8edf3}
.tg-shell-topbar .tg-top-actions{display:flex;align-items:center;justify-content:flex-end;gap:16px;flex:1;min-width:0}
.tg-shell-topbar .tg-global-search{position:relative;display:flex;align-items:center;gap:9px;width:min(420px,42vw);height:40px;padding:0 12px;border:1px solid #e0e7ef;border-radius:11px;background:#f7f9fc;color:#718096}
.tg-shell-topbar .tg-global-search:focus-within{border-color:#9bb3ee;background:#fff;box-shadow:0 0 0 3px rgba(49,95,218,.09)}
.tg-shell-topbar .tg-global-search>span{font-size:20px;line-height:1}
.tg-shell-topbar .tg-global-search input{flex:1;min-width:0;border:0;outline:0;background:transparent;color:#17243a;font:inherit;font-size:12px}
.tg-shell-topbar .tg-global-search kbd{padding:3px 5px;border:1px solid #e1e6ed;border-radius:5px;background:#fff;color:#94a0af;font-size:9px;white-space:nowrap}
.tg-search-results{position:absolute;top:calc(100% + 7px);right:180px;z-index:160;width:min(480px,calc(100vw - 28px));max-height:420px;overflow:auto;padding:7px;border:1px solid #e4eaf1;border-radius:13px;background:#fff;box-shadow:0 18px 45px rgba(23,36,58,.17)}
.tg-search-results[hidden]{display:none}
.tg-search-result{display:flex;flex-direction:column;gap:3px;padding:10px;border-radius:8px;color:#25364c;text-decoration:none}
.tg-search-result:hover,.tg-search-result:focus{outline:0;background:#f3f6fb}
.tg-search-result strong{font-size:12px}.tg-search-result small{color:#8290a2;font-size:10px}
.tg-search-group{padding:8px 10px 4px;color:#8491a2;font-size:9px;font-weight:850;letter-spacing:.1em;text-transform:uppercase}
.tg-user-menu{position:relative;flex:0 0 auto}
.tg-shell-topbar .tg-user-menu>summary{display:flex;align-items:center;gap:9px;cursor:pointer;list-style:none}
.tg-shell-topbar .tg-user-menu>summary::-webkit-details-marker{display:none}\n.tg-shell-topbar .tg-user-menu>summary:after{content:none}
.tg-user-menu .tg-avatar{display:grid;place-items:center;width:38px;height:38px;border:2px solid #e7edfa;border-radius:50%;background:linear-gradient(145deg,#eaf0ff,#dce6fb);color:#294f9f;font-size:12px;font-weight:850}
.tg-user-summary{display:flex;flex-direction:column;gap:2px;min-width:0}
.tg-user-summary strong{max-width:160px;overflow:hidden;color:#24354b;font-size:11px;text-overflow:ellipsis;white-space:nowrap}
.tg-user-summary small,.tg-user-menu-identity small{color:#8491a2;font-size:9px}
.tg-user-chevron{color:#8491a2;font-size:14px}
.tg-shell-topbar .tg-user-menu-panel{position:absolute;top:calc(100% + 12px);right:0;z-index:180;width:250px;max-height:min(72vh,560px);overflow-y:auto;overscroll-behavior:contain;padding:9px;border:1px solid #e4eaf1;border-radius:14px;background:#fff;box-shadow:0 18px 45px rgba(23,36,58,.17)}
.tg-user-menu-identity{display:flex;align-items:center;gap:10px;padding:8px 8px 12px;border-bottom:1px solid #edf0f5;margin-bottom:6px}
.tg-user-menu-identity>span:last-child{display:flex;flex-direction:column;gap:3px;min-width:0}
.tg-user-menu-identity strong{color:#25364c;font-size:12px}
.tg-shell-topbar .tg-user-menu-panel>a,.tg-shell-topbar .tg-user-menu-panel button{display:flex;align-items:center;gap:10px;width:100%;padding:10px;border:0;border-radius:8px;background:transparent;color:#415168;font:inherit;font-size:11px;text-align:left;text-decoration:none;cursor:pointer}
.tg-shell-topbar .tg-user-menu-panel>a:hover,.tg-shell-topbar .tg-user-menu-panel button:hover{background:#f3f6fb}
.tg-shell-topbar .tg-user-menu-panel form{margin:0}
.tg-shell-topbar .tg-user-menu-panel form button{color:#b54747}
.tg-menu-divider{height:1px;margin:5px 0;background:#edf0f5}
.tg-display-settings{padding:7px 8px 5px}
.tg-display-label{display:block;margin:3px 0 7px;color:#8793a4;font-size:9px;font-weight:850;letter-spacing:.09em;text-transform:uppercase}
.tg-display-options{display:flex;flex-wrap:wrap;gap:4px;margin-bottom:10px}
.tg-shell-topbar .tg-user-menu-panel .tg-display-options button{width:auto;padding:6px 8px;border:1px solid #e5eaf1;border-radius:7px;background:#f8fafc;color:#526178;font-size:9px}
.tg-shell-topbar .tg-user-menu-panel .tg-display-options button[aria-pressed="true"]{border-color:#a9bced;background:#eef3ff;color:#315fda;font-weight:800}
.tg-display-device{display:flex;align-items:center;gap:7px;padding:5px 0;color:#718096;font-size:10px}
.tg-display-device input{accent-color:#315fda}
.tg-shell-topbar .tg-user-menu-panel .tg-display-reset{justify-content:center;margin-top:3px;padding:7px;color:#64748b;font-size:10px}

@media(max-width:760px){.tg-shell-topbar{flex-wrap:wrap;padding:10px 13px;gap:10px}.tg-shell-topbar .tg-top-actions{flex:1 1 100%;justify-content:space-between;gap:9px}.tg-shell-topbar .tg-global-search{width:auto;flex:1}.tg-shell-topbar .tg-global-search kbd{display:none}.tg-user-summary{display:none}.tg-search-results{top:100%;right:10px}.tg-shell-topbar .tg-user-menu-panel{position:fixed;top:110px;right:12px;bottom:auto;width:min(300px,calc(100vw - 24px));max-height:calc(100dvh - 124px);overflow-y:auto;display:flex;flex-direction:column}.tg-shell-topbar .tg-user-menu-panel .tg-display-settings{order:-1}.tg-shell-topbar .tg-user-menu-panel .tg-display-options button{min-height:34px;padding:8px 10px}}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const search = document.getElementById('tg-global-search-input');
  const panel = document.getElementById('tg-global-search-results');
  if (!search || !panel || search.dataset.bound) return;
  search.dataset.bound = '1';
  let timer = null, activeRequest = 0;
  const render = (payload) => {
    panel.replaceChildren();
    const groups = payload?.groups || [];
    if (groups.length) {
      const empty = document.createElement('div'); empty.className='tg-search-result';
      empty.innerHTML='<strong>Browse your workspace</strong><small>Jump to any section available to your role.</small>';
      panel.appendChild(empty);
    }
    if (!groups.length) {
      const empty = document.createElement('div'); empty.className='tg-search-result';
      empty.innerHTML='<strong>No exact match found</strong><small>Try a student name, module, or browse the available sections below.</small>';
      panel.appendChild(empty);
      const browse=document.createElement('a'); browse.className='tg-search-result'; browse.href='{{ route('tagore.operations.index') }}';
      browse.innerHTML='<strong>Browse all available operations</strong><small>Open your role-authorised module directory</small>'; panel.appendChild(browse);
    }
    groups.forEach(group => {
      const heading=document.createElement('div'); heading.className='tg-search-group'; heading.textContent=group.label; panel.appendChild(heading);
      (group.items||[]).forEach(item => {
        const link=document.createElement('a'); link.className='tg-search-result'; link.href=item.url;
        const title=document.createElement('strong'); title.textContent=item.title;
        const detail=document.createElement('small'); detail.textContent=item.subtitle||'Open result';
        link.append(title,detail); panel.appendChild(link);
      });
    });
    panel.hidden=false;
  };
  search.addEventListener('input', () => {
    clearTimeout(timer);
    const requestId=++activeRequest;
    const q=search.value.trim();
    if(q.length<2){panel.hidden=true;panel.replaceChildren();return;}
    timer=setTimeout(async()=>{
      try{
        const response=await fetch('{{ route('tagore.search') }}?q='+encodeURIComponent(q),{headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'});
        if(!response.ok) throw new Error('Search unavailable');
        const data=await response.json();
        if(requestId===activeRequest) render(data);
      }catch(error){
        if(requestId===activeRequest){panel.replaceChildren();const item=document.createElement('div');item.className='tg-search-result';item.textContent='Search is temporarily unavailable. Use the workspace sections to browse.';panel.appendChild(item);panel.hidden=false;}
      }
    },180);
  });
  search.addEventListener('focus',()=>{if(panel.childElementCount)panel.hidden=false;});
  search.addEventListener('keydown',event=>{if(event.key==='Escape'){search.value='';panel.hidden=true;search.blur();}if(event.key==='Enter'){const first=panel.querySelector('a');if(first)location.href=first.href;}});
  document.addEventListener('click',event=>{if(!panel.contains(event.target)&&!search.contains(event.target))panel.hidden=true;});

  const menu=document.querySelector('.tg-shell-topbar .tg-user-menu-panel');
  if(menu && !menu.dataset.displayBound){
    menu.dataset.displayBound='1';
    const scaleButtons=[...menu.querySelectorAll('[data-tg-scale]')];
    const densityButtons=[...menu.querySelectorAll('[data-tg-density]')];
    const localToggle=menu.querySelector('[data-tg-local]');
    const scaleKey='tagore-display-scale',densityKey='tagore-display-density';
    const applyScale=value=>{
      const scale=String(value||'100');
      document.documentElement.style.zoom=scale==='100'?'1':(scale+'%');
      scaleButtons.forEach(button=>button.setAttribute('aria-pressed',button.dataset.tgScale===scale?'true':'false'));
    };
    const applyDensity=value=>{
      const compact=value==='compact';
      document.body.classList.toggle('tg-compact-ui',compact);
      densityButtons.forEach(button=>button.setAttribute('aria-pressed',button.dataset.tgDensity===(compact?'compact':'normal')?'true':'false'));
    };
    const loadSettings=()=>{
      applyScale(localStorage.getItem(scaleKey)||'100');
      applyDensity(localStorage.getItem(densityKey)||'normal');
    };
    scaleButtons.forEach(button=>button.addEventListener('click',()=>{
      applyScale(button.dataset.tgScale);
      if(localToggle?.checked)localStorage.setItem(scaleKey,button.dataset.tgScale);
    }));
    densityButtons.forEach(button=>button.addEventListener('click',()=>{
      applyDensity(button.dataset.tgDensity);
      if(localToggle?.checked)localStorage.setItem(densityKey,button.dataset.tgDensity);
    }));
    localToggle?.addEventListener('change',()=>{
      if(!localToggle.checked){localStorage.removeItem(scaleKey);localStorage.removeItem(densityKey);}
      else {localStorage.setItem(scaleKey,document.documentElement.style.zoom==='1'?'100':document.documentElement.style.zoom.replace('%',''));localStorage.setItem(densityKey,document.body.classList.contains('tg-compact-ui')?'compact':'normal');}
    });
    menu.querySelector('[data-tg-reset]')?.addEventListener('click',()=>{
      localStorage.removeItem(scaleKey);localStorage.removeItem(densityKey);
      if(localToggle)localToggle.checked=true;
      applyScale('100');applyDensity('normal');
    });
    loadSettings();
  }
  document.addEventListener('keydown',event=>{if((event.ctrlKey||event.metaKey)&&event.key==='/'){event.preventDefault();search.focus();search.select();}});
});
</script>
