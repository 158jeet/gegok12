@extends('layouts.app')
@section('base-content')
<link rel="stylesheet" href="{{ asset('tagore-erp.css') . '?v=20261214-visual-system1' }}">
<div class="tg-app"><div class="tg-shell">
<header class="tg-topbar"><div class="tg-brand"><div class="tg-logo">T</div><div><strong>TagoreK12</strong><span>Attendance pass & scanner</span></div></div><a class="tg-btn" href="{{ route('tagore.dashboard') }}">ERP Home</a></header>
@if(session('success'))<div class="tg-alert success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="tg-alert danger" role="alert">{{ $errors->first() }}</div>@endif
<section class="tg-hero"><div><span class="tg-eyebrow">Attendance control</span><h1>Single-use attendance pass</h1><p>A pass is bound to one active student/class, expires after 10 minutes, and can record attendance only once.</p></div></section>
@if($roles->contains('PARENT') || $roles->contains('STUDENT'))<section class="tg-card"><h2>Issue a student pass</h2>
<form method="POST" action="{{ route('tagore.attendance.qr.issue') }}" class="tg-form">@csrf
@if($roles->contains('PARENT'))<label class="tg-field"><span>Child</span><select name="student_id" required>@foreach($children as $child)<option value="{{ $child->id }}">{{ $child->name }}</option>@endforeach</select></label>@endif
<button class="tg-btn primary" type="submit">Issue 10-minute attendance pass</button></form>
@if(session('attendance_qr_token'))<div class="tg-alert success" style="margin-top:16px"><b>Pass issued for student #{{ session('attendance_qr_student') }}</b><p>Show this one-time code to the school attendance desk. Keep it private; it expires shortly and is invalid after one successful scan.</p><div style="display:flex;flex-wrap:wrap;gap:18px;align-items:center;margin:12px 0"><qrcode-vue value="{{ session('attendance_qr_token') }}" :size="220" level="H"></qrcode-vue><div><code id="attendance-pass" style="display:block;overflow-wrap:anywhere;font-size:18px;letter-spacing:1px">{{ session('attendance_qr_token') }}</code><button class="tg-btn" type="button" onclick="navigator.clipboard.writeText(document.getElementById('attendance-pass').textContent)">Copy pass code</button></div></div></div>@endif
</section>@endif
@if($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','TEACHER'])->isNotEmpty())<section class="tg-card"><h2>Scan student attendance pass</h2><p class="muted">Use the camera to read a QR token presented by the family app, or enter the pass code manually. The server verifies expiry, student class and single-use status.</p>
<div class="tg-grid"><div><video id="attendance-qr-video" playsinline style="width:100%;max-width:420px;border-radius:12px;background:#111;display:none"></video><button class="tg-btn" id="attendance-qr-start" type="button">Start camera scanner</button><p id="attendance-qr-status" class="muted" aria-live="polite"></p></div>
<form method="POST" action="{{ route('tagore.attendance.qr.scan') }}" class="tg-form">@csrf
<label class="tg-field"><span>Scanned / entered pass code</span><input id="attendance-qr-token" name="token" required minlength="32" maxlength="128" autocomplete="off"></label>
<label class="tg-field"><span>Session</span><select name="session"><option value="forenoon">Forenoon</option><option value="afternoon">Afternoon</option></select></label>
<button class="tg-btn primary" type="submit">Verify and mark present</button></form></div></section>@endif
</div></div>
<script>
(() => { const start=document.getElementById('attendance-qr-start'), video=document.getElementById('attendance-qr-video'), input=document.getElementById('attendance-qr-token'), status=document.getElementById('attendance-qr-status'); if(!start||!video||!input)return; start.addEventListener('click',async()=>{ if(!('BarcodeDetector' in window)||!navigator.mediaDevices?.getUserMedia){status.textContent='This browser does not support camera QR scanning. Enter the pass code manually.';return;} try{const detector=new BarcodeDetector({formats:['qr_code']});const stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:'environment'}});video.srcObject=stream;video.style.display='block';await video.play();status.textContent='Camera active. Hold the QR code steady in view.';const scan=async()=>{if(video.readyState>=2&&!input.value){const codes=await detector.detect(video);if(codes.length&&/^[A-Za-z0-9]{32,128}$/.test(codes[0].rawValue)){input.value=codes[0].rawValue;status.textContent='QR pass captured. Submit the form to verify attendance.';stream.getTracks().forEach(track=>track.stop());return;}}if(video.srcObject)requestAnimationFrame(scan);};requestAnimationFrame(scan);}catch(e){status.textContent='Camera access failed. Check browser permission or enter the pass code manually.';}});})();
</script>
@endsection