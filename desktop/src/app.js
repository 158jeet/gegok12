const DB = 'tagorek12';
const VER = 1;
const state = {
  server: localStorage.getItem('tagore_server') || '',
  token: null,
  deviceUuid: localStorage.getItem('tagore_device_uuid') || crypto.randomUUID(),
  students: [],
  classes: [],
  attendance: [],
  session: 'forenoon',
  conflicts: [],
  serverTime: null
};
const $ = (id) => document.getElementById(id);
$('server').value = state.server;
localStorage.setItem('tagore_device_uuid', state.deviceUuid);

function db() {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open(DB, VER);
    request.onupgradeneeded = () => {
      const database = request.result;
      if (!database.objectStoreNames.contains('kv')) database.createObjectStore('kv');
      if (!database.objectStoreNames.contains('outbox')) database.createObjectStore('outbox', { keyPath: 'client_change_id' });
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}
async function put(store, key, value) {
  const database = await db();
  return new Promise((resolve, reject) => {
    const transaction = database.transaction(store, 'readwrite');
    transaction.objectStore(store).put(value, key);
    transaction.oncomplete = resolve;
    transaction.onerror = () => reject(transaction.error);
  });
}
async function get(store, key) {
  const database = await db();
  return new Promise((resolve, reject) => {
    const transaction = database.transaction(store);
    const request = transaction.objectStore(store).get(key);
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}
async function all(store) {
  const database = await db();
  return new Promise((resolve, reject) => {
    const transaction = database.transaction(store);
    const request = transaction.objectStore(store).getAll();
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });
}
async function del(store, key) {
  const database = await db();
  return new Promise((resolve, reject) => {
    const transaction = database.transaction(store, 'readwrite');
    transaction.objectStore(store).delete(key);
    transaction.oncomplete = resolve;
    transaction.onerror = () => reject(transaction.error);
  });
}
async function api(path, options = {}) {
  const headers = { Accept: 'application/json', 'Content-Type': 'application/json', ...(options.headers || {}) };
  if (state.token) headers.Authorization = 'Bearer ' + state.token;
  const response = await fetch(state.server.replace(/\/$/, '') + path, { ...options, headers });
  if (!response.ok) {
    const body = await response.text();
    let message = body || 'Request failed (' + response.status + ').';
    try { message = JSON.parse(body).message || message; } catch (_) {}
    throw new Error(message);
  }
  return response.status === 204 ? null : response.json();
}
function esc(value) {
  return String(value ?? '').replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  })[character]);
}
function setStatus(message) {
  $('syncState').textContent = message;
}
async function login() {
  try {
    state.server = $('server').value.trim().replace(/\/$/, '');
    if (!/^https?:\/\//i.test(state.server)) throw new Error('Enter the ERP server URL including https://.');
    localStorage.setItem('tagore_server', state.server);
    const result = await api('/api/v2/tagore/sync/login', {
      method: 'POST',
      body: JSON.stringify({
        login: $('login').value.trim(),
        password: $('password').value,
        device_uuid: state.deviceUuid,
        platform: 'windows',
        app_version: '0.2.0'
      })
    });
    state.token = result.token;
    await put('kv', 'session', { token: result.token, user: result.user, device: result.device });
    $('loginView').hidden = true;
    $('appView').hidden = false;
    await bootstrap();
  } catch (error) {
    $('loginError').textContent = error.message;
  }
}
async function bootstrap() {
  const result = await api('/api/v2/tagore/sync/bootstrap', {
    method: 'POST',
    body: JSON.stringify({ device_uuid: state.deviceUuid })
  });
  state.students = result.students || [];
  state.classes = result.classes || [];
  state.attendance = result.today_attendance || [];
  state.serverTime = result.server_time || new Date().toISOString();
  await put('kv', 'bootstrap', result);
  render();
  await loadConflicts();
  setStatus('Online · ' + new Date().toLocaleTimeString());
  await sync();
}
async function queue(student, status) {
  if (!student) return;
  const existing = state.attendance.find((row) =>
    String(row.user_id) === String(student.id) &&
    String(row.standardLink_id) === String(student.standardLink_id) &&
    row.session === state.session
  );
  if (!existing?.updated_at && !state.serverTime) {
    setStatus('Reconnect once to establish the server version before recording offline attendance.');
    return;
  }
  const now = new Date();
  const localDate = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
  const change = {
    client_change_id: crypto.randomUUID(),
    entity: 'attendance',
    operation: 'upsert',
    occurred_at: new Date().toISOString(),
    base_updated_at: existing?.updated_at || state.serverTime,
    payload: {
      student_id: student.id,
      standard_link_id: student.standardLink_id,
      date: localDate,
      session: state.session,
      status,
      remarks: null
    }
  };
  await put('outbox', change.client_change_id, change);
  renderPending();
  try { await sync(); } catch (_) { setStatus('Offline · saved locally; sync will retry.'); }
}
async function loadConflicts() {
  const result = await api('/api/v2/tagore/sync/conflicts?device_uuid=' + encodeURIComponent(state.deviceUuid));
  state.conflicts = result.conflicts || [];
  renderConflicts();
}
async function sync() {
  if (!state.token) return;
  const changes = await all('outbox');
  if (changes.length) {
    const result = await api('/api/v2/tagore/sync/push', {
      method: 'POST',
      body: JSON.stringify({ device_uuid: state.deviceUuid, changes })
    });
    for (const item of result.results || []) {
      if (item.status === 'applied' || item.status === 'kept_server') {
        await del('outbox', item.client_change_id);
      }
    }
  }
  await loadConflicts();
  renderPending();
  const pending = (await all('outbox')).length;
  setStatus(state.conflicts.length
    ? 'Online · ' + state.conflicts.length + ' attendance conflict(s) need review'
    : pending ? 'Online · ' + pending + ' change(s) pending'
      : 'Online · all changes synced');
}
async function resolveConflict(clientChangeId, resolution) {
  const buttons = document.querySelectorAll('[data-change-id="' + CSS.escape(clientChangeId) + '"]');
  buttons.forEach((button) => { button.disabled = true; });
  try {
    await api('/api/v2/tagore/sync/conflicts/' + encodeURIComponent(clientChangeId) + '/resolve', {
      method: 'POST',
      body: JSON.stringify({ device_uuid: state.deviceUuid, resolution })
    });
    await del('outbox', clientChangeId);
    await bootstrap();
    setStatus(resolution === 'keep_server'
      ? 'Conflict resolved · server attendance retained'
      : 'Conflict resolved · offline attendance applied');
  } catch (error) {
    $('conflictError').textContent = error.message + ' Refresh the conflict before deciding again.';
    buttons.forEach((button) => { button.disabled = false; });
    try { await loadConflicts(); } catch (_) {}
  }
}
function renderConflicts() {
  const panel = $('conflictPanel');
  const container = $('conflicts');
  if (!panel || !container) return;
  panel.hidden = state.conflicts.length === 0;
  $('conflictCount').textContent = state.conflicts.length + ' unresolved';
  $('conflictError').textContent = '';
  container.innerHTML = state.conflicts.map((conflict) => {
    const client = JSON.stringify(conflict.client_payload || {}, null, 2);
    const server = JSON.stringify(conflict.server_snapshot || {}, null, 2);
    return '<article class="conflict">' +
      '<h3>Attendance · Student #' + esc(conflict.client_payload?.student_id || conflict.entity_id || '—') + '</h3>' +
      '<p>Captured ' + esc(conflict.created_at) + ' · Change ' + esc(conflict.client_change_id) + '</p>' +
      '<div class="comparison"><div><strong>Server version</strong><pre>' + esc(server) + '</pre></div>' +
      '<div><strong>Your offline version</strong><pre>' + esc(client) + '</pre></div></div>' +
      '<div class="actions"><button class="keep-server" data-change-id="' + esc(conflict.client_change_id) + '" data-resolution="keep_server">Keep server version</button>' +
      '<button class="use-client" data-change-id="' + esc(conflict.client_change_id) + '" data-resolution="use_client">Apply offline version</button></div></article>';
  }).join('');
  container.querySelectorAll('[data-resolution]').forEach((button) => {
    button.addEventListener('click', () => resolveConflict(button.dataset.changeId, button.dataset.resolution));
  });
}
function renderPending() {
  Promise.all([all('outbox')]).then(([pending]) => {
    $('pending').textContent = pending.length + ' pending · ' + state.conflicts.length + ' conflicts';
  });
}
function render() {
  $('classes').innerHTML = state.classes.map((item) =>
    '<div class="card"><strong>Class ' + esc(item.standardLink_id) + '</strong></div>'
  ).join('');
  $('students').innerHTML = state.students.map((student) => {
    const attendance = state.attendance.find((row) =>
      String(row.user_id) === String(student.id) &&
      String(row.standardLink_id) === String(student.standardLink_id) &&
      row.session === state.session
    );
    const label = attendance ? (Number(attendance.status) === 1 ? 'Present' : 'Absent') : 'Not marked';
    return '<article class="student"><h3>' + esc(student.name || 'Student') + '</h3>' +
      '<small>Roll: ' + esc(student.roll_number || '—') + ' · ' + esc(label) + '</small>' +
      '<div class="actions"><button class="present" data-id="' + esc(student.id) + '">Present</button>' +
      '<button class="absent" data-id="' + esc(student.id) + '">Absent</button></div></article>';
  }).join('');
  document.querySelectorAll('.present').forEach((button) => {
    button.onclick = () => queue(state.students.find((student) => String(student.id) === button.dataset.id), 1);
  });
  document.querySelectorAll('.absent').forEach((button) => {
    button.onclick = () => queue(state.students.find((student) => String(student.id) === button.dataset.id), 0);
  });
  renderPending();
}
async function restore() {
  const session = await get('kv', 'session');
  if (!session) return;
  state.token = session.token;
  try {
    const cached = await get('kv', 'bootstrap');
    if (cached) {
      state.students = cached.students || [];
      state.classes = cached.classes || [];
      state.attendance = cached.today_attendance || [];
      state.serverTime = cached.server_time || null;
      render();
      $('loginView').hidden = true;
      $('appView').hidden = false;
      setStatus('Offline · cached attendance ready');
    }
    await bootstrap();
  } catch (_) {
    setStatus('Offline · cached attendance and pending changes retained');
  }
}
$('loginButton').onclick = login;
$('session').onchange = () => { state.session = $('session').value; render(); };
$('refreshButton').onclick = () => bootstrap().catch((error) => setStatus('Refresh failed · ' + error.message));
$('syncButton').onclick = () => sync().catch((error) => setStatus('Sync paused · ' + error.message));
restore().catch((error) => setStatus('Local storage unavailable · ' + error.message));
