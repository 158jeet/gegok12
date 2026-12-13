@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261212-offline-safety' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Offline Campus Safety</span></div></div><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
<section class="tg-hero"><div><span class="tg-eyebrow">Guard desk · offline-first</span><h1>Campus incident capture</h1><p>Record an incident even when the network is unavailable. Entries are stored on this device and synchronised automatically when the connection returns.</p></div></section>
@if($errors->any())<div class="tg-alert danger">{{ $errors->first() }}</div>@endif
<section class="tg-card"><h2>New incident</h2><form id="offline-incident-form" class="tg-form">
<div class="tg-grid">
<label class="tg-field"><span>Institution</span><select name="institution_id" required>@foreach($institutions as $institution)<option value="{{ $institution->id }}">{{ $institution->display_name }}</option>@endforeach</select></label>
<label class="tg-field"><span>Incident type</span><select name="incident_type" required><option value="injury">Injury</option><option value="medical">Medical</option><option value="security">Security</option><option value="bullying">Bullying / safeguarding</option><option value="property_damage">Property damage</option><option value="other">Other</option></select></label>
<label class="tg-field"><span>Severity</span><select name="severity" required><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option><option value="critical">Critical</option></select></label>
<label class="tg-field"><span>Occurred at</span><input type="datetime-local" name="occurred_at" value="{{ now()->format('Y-m-d\\TH:i') }}" max="{{ now()->format('Y-m-d\\TH:i') }}" required></label>
<label class="tg-field"><span>Exact location</span><input name="location" maxlength="190" placeholder="Gate, block, floor, room" required></label>
<label class="tg-field"><span>Emergency contact name</span><input name="emergency_contact_name" maxlength="190"></label>
<label class="tg-field"><span>Emergency contact phone</span><input name="emergency_contact_phone" maxlength="30" inputmode="tel"></label>
<label class="tg-field" style="grid-column:1/-1"><span>Incident details / immediate action taken</span><textarea name="description" maxlength="5000" required></textarea></label>
</div><button class="tg-btn primary" type="submit">Save incident on this device</button>
</form><p id="offline-incident-status" class="tg-muted" role="status" aria-live="polite">Checking local offline storage…</p></section>
<section class="tg-card"><h2>Pending synchronisation</h2><p>Do not clear browser data until every entry shows as synchronised.</p><div id="offline-incident-queue" class="tg-table-wrap" aria-live="polite">Loading queue…</div></section>
</div></div>
<meta name="csrf-token" content="{{ csrf_token() }}">
<script>
(() => {
    const form = document.getElementById('offline-incident-form');
    const status = document.getElementById('offline-incident-status');
    const queue = document.getElementById('offline-incident-queue');
    const endpoint = @json(route('tagore.security.offline.sync'));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const databaseName = 'tagore-campus-safety-offline-v1';
    let database = null;
    const requestValue = request => new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
    const openDatabase = () => new Promise((resolve, reject) => {
        const request = indexedDB.open(databaseName, 1);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains('incidents')) db.createObjectStore('incidents', { keyPath: 'client_reference' });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
    const allRecords = async () => requestValue(database.transaction('incidents', 'readonly').objectStore('incidents').getAll());
    const saveRecord = record => requestValue(database.transaction('incidents', 'readwrite').objectStore('incidents').put(record));
    const removeRecord = key => requestValue(database.transaction('incidents', 'readwrite').objectStore('incidents').delete(key));
    const renderQueue = async () => {
        const records = await allRecords();
        if (!records.length) { queue.textContent = 'No pending incidents on this device.'; return; }
        const table = document.createElement('table');
        table.innerHTML = '<thead><tr><th>Local reference</th><th>Type / severity</th><th>When / location</th><th>Sync status</th></tr></thead>';
        const body = document.createElement('tbody');
        records.forEach(record => {
            const row = document.createElement('tr');
            [record.client_reference, record.incident_type + ' / ' + record.severity,
             record.occurred_at + ' · ' + record.location, record.last_error || 'Waiting for connection'].forEach(value => {
                const cell = document.createElement('td'); cell.textContent = value; row.appendChild(cell);
            });
            body.appendChild(row);
        });
        table.appendChild(body); queue.replaceChildren(table);
    };
    const flushQueue = async () => {
        if (!database) return;
        if (!navigator.onLine) { status.textContent = 'Offline: incidents are safely queued on this device.'; await renderQueue(); return; }
        const records = await allRecords();
        if (!records.length) { status.textContent = 'Online · no pending incidents.'; await renderQueue(); return; }
        let synced = 0;
        for (const record of records) {
            try {
                const response = await fetch(endpoint, {
                    method: 'POST', credentials: 'same-origin',
                    headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},
                    body: JSON.stringify(record)
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok) {
                    record.last_error = result.message || ('Sync failed (' + response.status + ')');
                    await saveRecord(record);
                    continue;
                }
                await removeRecord(record.client_reference);
                synced++;
            } catch (error) {
                record.last_error = 'Network unavailable; will retry automatically.';
                await saveRecord(record);
                break;
            }
        }
        status.textContent = synced + ' incident(s) synchronised. ' + (await allRecords()).length + ' still pending.';
        await renderQueue();
    };
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const values = Object.fromEntries(new FormData(form).entries());
        values.client_reference = (crypto.randomUUID ? crypto.randomUUID() : ([1e7]+-1e3+-4e3+-8e3+-1e11).replace(/[018]/g, c => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16)));
        values.last_error = '';
        try {
            await saveRecord(values);
            form.reset();
            status.textContent = 'Saved locally. Synchronising when possible…';
            await renderQueue();
            await flushQueue();
        } catch (error) {
            status.textContent = 'This browser cannot save offline entries. Keep the page open and retry when storage is available.';
        }
    });
    try {
        openDatabase().then(db => { database = db; status.textContent = navigator.onLine ? 'Online · local queue ready.' : 'Offline · local queue ready.'; renderQueue().then(flushQueue); });
    } catch (error) {
        status.textContent = 'Offline storage is unavailable in this browser.';
    }
    window.addEventListener('online', flushQueue);
    window.addEventListener('focus', flushQueue);
})();
</script>
@endsection
